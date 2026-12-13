<?php

namespace AiphraCore\Queries;

use AiphraCore\Exceptions\{AiphraCoreException, ValidationException};
use AiphraCore\Objects\Events\{Event, EventData, EventMutationResult};
use AiphraCore\Sources\{EventWriter, EventWriteValidator, Reader};
use Closure;
use DateTimeImmutable;

/**
 * Запрос к источнику, который записывает события по одному.
 *
 * @extends EventQuery<Reader&EventWriter>
 */
final class EditableEventQuery extends EventQuery implements EventMutations {
    /**
     * Привязать запрос к драйверу чтения и записи.
     */
    public function __construct(Reader&EventWriter $reader, string $calendarId) {
        parent::__construct($reader, $calendarId);
    }

    /**
     * Дополнить проверку EventData ограничениями конкретного источника при их наличии.
     */
    public function validateWrite(?Event $current, ?EventData $data): void {
        if ($this->reader instanceof EventWriteValidator) {
            $this->reader->validateEvent($this->calendarId, $current, $data);
        }
    }

    /**
     * Проверить обязательные значения до обращения к источнику.
     */
    public function add(): Event {
        $fields = $this->fields();
        if (!isset($fields['title'], $fields['start'], $fields['end'])) {
            throw new ValidationException('Creating an event requires a title, start and end.');
        }

        return $this->reader->createEvent($this->calendarId, new EventData(...$fields));
    }

    /**
     * Дополнить правку текущими значениями каждой записи. Пустая правка только читает.
     */
    public function edit(): EventMutationResult {
        $fields = $this->fields();
        if ($fields === []) {
            return $this->mutate(null);
        }

        return $this->mutate(function (Event $current) use ($fields): Event {
            $data = new EventData(
                $fields['title'] ?? $current->title,
                $fields['start'] ?? $current->start,
                $fields['end'] ?? $current->end,
                $fields['allDay'] ?? $current->allDay,
                $fields['description'] ?? $current->description,
                $fields['location'] ?? $current->location,
            );

            return $this->reader->updateEvent($this->calendarId, $current, $data);
        });
    }

    /**
     * Удалить выбранные записи и вернуть их прежние значения.
     */
    public function del(): EventMutationResult {
        return $this->mutate(function (Event $current): Event {
            $this->reader->deleteEvent($this->calendarId, $current);

            return $current;
        });
    }

    /**
     * Применить фильтры и пагинацию до первой записи. Обработать каждый ID один раз.
     *
     * @param (Closure(Event): Event)|null $write
     */
    private function mutate(?Closure $write): EventMutationResult {
        $selection = $this->selection();
        if ($write !== null && $selection->groups === [] && $selection->limit === null) {
            throw new ValidationException('Select events with a filter or limit before editing or deleting.');
        }
        $succeeded = $failed = [];
        foreach ($this->get() as $event) {
            $id = $event->id;
            if (isset($succeeded[$id]) || isset($failed[$id])) {
                continue;
            }
            try {
                $succeeded[$id] = $write === null ? $event : $write($event);
            } catch (AiphraCoreException $error) {
                $failed[$id] = $error;
            }
        }

        return new EventMutationResult($succeeded, $failed);
    }

    /**
     * Отклонить неизвестные поля и неверные типы до чтения выборки.
     *
     * @return array{title?: string, start?: DateTimeImmutable, end?: DateTimeImmutable, allDay?: bool, description?: string, location?: string}
     */
    private function fields(): array {
        $fields = [];
        foreach ($this->values as $field => $value) {
            if (!in_array($field, ['title', 'start', 'end', 'allDay', 'description', 'location'], true)) {
                throw new ValidationException("Cannot write event field: $field.");
            }
            if ($value === null) {
                continue;
            }
            if ($field === 'allDay' && is_bool($value)) {
                $fields['allDay'] = $value;
            } elseif (($field === 'start' || $field === 'end') && $value instanceof DateTimeImmutable) {
                $fields[$field] = $value;
            } elseif (in_array($field, ['title', 'description', 'location'], true) && is_string($value)) {
                $fields[$field] = $value;
            } else {
                throw new ValidationException("Invalid value for event field: $field.");
            }
        }

        return $fields;
    }
}

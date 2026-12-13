<?php

namespace AiphraCore\CalDav\Event;

use AiphraCore\CalDav\Client;
use AiphraCore\CalDav\Event\ICalendar\EventDates;
use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Exceptions\{UnsupportedOperationException, ValidationException};
use AiphraCore\Objects\Events\{Event, EventData, EventMutationResult};
use AiphraCore\Queries\{EventMutations, EventQuery};
use DateTimeImmutable;

/**
 * Запрос чтения и записи событий CalDAV.
 *
 * @extends EventQuery<Client>
 */
class EditableEventQuery extends EventQuery implements EventMutations {
    /**
     * Проверить точность дат и доступность полей до первой сетевой записи.
     */
    public function validateWrite(?Event $current, ?EventData $data): void {
        if ($data === null) {
            return;
        }
        if ($current !== null && $current->allDay !== $data->allDay) {
            throw new UnsupportedOperationException('CalDAV cannot change the allDay flag.');
        }
        EventDates::validate($data->start, $data->end, $data->allDay);
    }

    /**
     * Создать событие в выбранном календаре.
     */
    public function add(): Event {
        $values = $this->eventValues(EventField::CustomAllDay);
        ['title' => $title, 'start' => $start, 'end' => $end] = $values;
        $allDay = $this->values[EventField::CustomAllDay->value] ?? false;
        if ($title === null || $start === null || $end === null || !is_bool($allDay)) {
            throw new ValidationException('Creating an event requires a title, start, end and an optional boolean allDay.');
        }

        return $this->reader->createEvent(
            $this->calendarId,
            title: $title,
            start: $start,
            end: $end,
            description: $values['description'],
            location: $values['location'],
            allDay: $allDay,
        );
    }

    /**
     * Обновить выбранные события и вернуть результат по каждому ID.
     */
    public function edit(): EventMutationResult {
        return $this->reader->updateEvents($this->calendarId, $this->selection(), ...$this->eventValues());
    }

    /**
     * Удалить события текущей выборки.
     */
    public function del(): EventMutationResult {
        return $this->reader->deleteEvents($this->calendarId, $this->selection());
    }

    /**
     * Собрать поля записи. При редактировании null сохраняет значение.
     *
     * @return array{title:?string, start:?DateTimeImmutable, end:?DateTimeImmutable, description:?string, location:?string}
     */
    protected function eventValues(EventField ...$extraFields): array {
        $arguments = [
            'title' => $this->text(EventField::Title),
            'start' => $this->date(EventField::Start),
            'end' => $this->date(EventField::End),
            'description' => $this->text(EventField::Description),
            'location' => $this->text(EventField::Location),
        ];
        $allowed = $arguments;
        foreach ($extraFields as $field) {
            $allowed[$field->value] = null;
        }
        $unsupported = array_diff_key($this->values, $allowed);
        if ($unsupported !== []) {
            throw new ValidationException('Cannot write event fields: ' . implode(', ', array_keys($unsupported)) . '.');
        }

        return $arguments;
    }

    /**
     * Прочитать текстовое поле для записи.
     */
    private function text(EventField $field): ?string {
        $value = $this->values[$field->value] ?? null;
        if ($value === null || is_string($value)) {
            return $value;
        }
        throw new ValidationException("Event field {$field->value} must be a string.");
    }

    /**
     * Прочитать дату для записи.
     */
    private function date(EventField $field): ?DateTimeImmutable {
        $value = $this->values[$field->value] ?? null;
        if ($value === null || $value instanceof DateTimeImmutable) {
            return $value;
        }
        throw new ValidationException("Event field {$field->value} must be DateTimeImmutable.");
    }
}

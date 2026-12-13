<?php

namespace Example\Calendar;

use AiphraCore\Exceptions\{ProviderException, ResourceNotFoundException};
use AiphraCore\Objects\Calendars\{Calendar, EventPermissions};
use AiphraCore\Objects\Events\{Event, EventData};
use AiphraCore\Queries\Selection;
use AiphraCore\Sources\{EventWriter, Reader};

/**
 * Хранить календари одного примера до завершения процесса PHP.
 */
final class MemoryDriver implements Reader, EventWriter {
    /**
     * @var array<string, array<string, Event>>
     */
    private array $items = [];
    private int $sequence = 0;

    /**
     * Создать пустые календари с заданными идентификаторами.
     *
     * @param list<string> $ids
     */
    public function __construct(array $ids) {
        foreach ($ids as $id) {
            $this->items[$id] = [];
        }
    }

    /**
     * Перечислить все календари.
     */
    public function calendars(): iterable {
        foreach ($this->items as $id => $items) {
            yield $this->calendar((string) $id);
        }
    }

    /**
     * Вернуть метаданные и права на события.
     */
    public function calendar(string $id): Calendar {
        if (!isset($this->items[$id])) {
            throw new ResourceNotFoundException('Календарь не найден.');
        }

        return new Calendar($id, $id, 'UTC', new EventPermissions(true, true, true));
    }

    /**
     * Передать ядру все события. На коротком списке предварительный отбор не нужен.
     */
    public function events(string $calendarId, Selection $selection): iterable {
        $this->calendar($calendarId);

        return $this->items[$calendarId];
    }

    /**
     * Назначить новому событию собственный ID.
     */
    public function createEvent(string $calendarId, EventData $data): Event {
        $this->calendar($calendarId);

        return $this->save($calendarId, 'event-' . ++$this->sequence, $data);
    }

    /**
     * Заменить выбранную версию события, сохранив ID.
     */
    public function updateEvent(string $calendarId, Event $current, EventData $data): Event {
        $this->checkVersion($calendarId, $current);

        return $this->save($calendarId, $current->id, $data);
    }

    /**
     * Удалить выбранную версию события.
     */
    public function deleteEvent(string $calendarId, Event $current): void {
        $this->checkVersion($calendarId, $current);
        unset($this->items[$calendarId][$current->id]);
    }

    /**
     * В пределах одного процесса каждая версия представлена отдельным объектом.
     */
    private function checkVersion(string $calendarId, Event $current): void {
        if (($this->items[$calendarId][$current->id] ?? null) !== $current) {
            throw new ProviderException('Событие удалено или изменено.');
        }
    }

    /**
     * Сохранить общие поля события и указать, какие данные заведомо отсутствуют.
     */
    private function save(string $calendarId, string $id, EventData $data): Event {
        $event = new Event(
            $id, $data->title, $data->start, $data->end, $data->allDay,
            attendees: [], description: $data->description, location: $data->location,
            knownAbsentFields: $data->location === null ? ['location'] : [],
        );
        $this->items[$calendarId][$id] = $event;

        return $event;
    }
}

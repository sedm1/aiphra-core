<?php

use AiphraCore\Exceptions\{ProviderException, ResourceNotFoundException};
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Calendars\EventPermissions;
use AiphraCore\Objects\Events\{Event, EventData};
use AiphraCore\Queries\Selection;
use AiphraCore\Sources\{EventWriter, Reader};

/**
 * Локальные календари со счётчиками и проверкой версии объекта при записи.
 */
final class MemoryDriver implements Reader, EventWriter {
    public int $reads = 0;
    public int $writes = 0;
    public ?string $failOn = null;
    public ?string $unavailable = null;
    /**
     * @var array<string, EventPermissions>
     */
    public array $permissions = [];
    private int $sequence = 0;

    /**
     * Заполнить календари тестовыми событиями.
     *
     * @param array<string, list<Event>> $items
     */
    public function __construct(public array $items) {}

    /**
     * Перечислить календари.
     */
    public function calendars(): iterable {
        foreach ($this->items as $name => $events) {
            yield $this->calendar($name);
        }
    }

    /**
     * Найти календарь по ID.
     */
    public function calendar(string $id): Calendar {
        if (!isset($this->items[$id]) || $this->unavailable === $id) {
            throw new ResourceNotFoundException($id);
        }

        return new Calendar($id, $id, eventPermissions: $this->permissions[$id] ?? null);
    }

    /**
     * Передать ядру все записи без серверной фильтрации.
     */
    public function events(string $calendarId, Selection $selection): iterable {
        ++$this->reads;
        $this->calendar($calendarId);

        return $this->items[$calendarId];
    }

    /**
     * Присвоить идентификатор при создании.
     */
    public function createEvent(string $calendarId, EventData $data): Event {
        $this->check($calendarId);
        $event = $this->event('new-' . ++$this->sequence, $data);
        $this->items[$calendarId][] = $event;

        return $event;
    }

    /**
     * Заменить выбранную запись на новую версию.
     */
    public function updateEvent(string $calendarId, Event $current, EventData $data): Event {
        $index = $this->index($calendarId, $current);
        $event = $this->event($current->id, $data);
        $this->items[$calendarId][$index] = $event;

        return $event;
    }

    /**
     * Удалить выбранную запись.
     */
    public function deleteEvent(string $calendarId, Event $current): void {
        array_splice($this->items[$calendarId], $this->index($calendarId, $current), 1);
    }

    /**
     * Преобразовать поля в модель источника.
     */
    private function event(string $id, EventData $data): Event {
        return new Event($id, $data->title, $data->start, $data->end, $data->allDay,
            description: $data->description, location: $data->location);
    }

    /**
     * Проверить версию перед изменением.
     */
    private function index(string $calendarId, Event $current): int {
        $this->check($calendarId);
        $index = array_search($current, $this->items[$calendarId], true);
        if ($index === false || $this->failOn === $current->id) {
            throw new ProviderException('Stale event.', 409);
        }

        return $index;
    }

    /**
     * Смоделировать отказ конкретного календаря.
     */
    private function check(string $calendarId): void {
        ++$this->writes;
        if ($this->failOn === $calendarId) {
            throw new ProviderException('Write refused.');
        }
    }
}

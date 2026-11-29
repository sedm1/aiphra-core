<?php

use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\Event;
use AiphraCore\Queries\Selection;
use AiphraCore\Sources\Reader;

/**
 * Поля тестового источника.
 */
final class LocalField {
    public const Id = 'id';
    public const CustomDate = 'date';
    public const Title = 'title';
    public const Attendees = 'attendees';
}

/**
 * Источник с локальными данными и счётчиками чтения.
 */
final class LocalReadSource implements Reader {
    public int $requests = 0;
    public int $yieldedEvents = 0;

    /**
     * Подготовить события источника.
     *
     * @param list<Event> $events
     */
    public function __construct(private array $events) {}

    /**
     * Вернуть список календарей.
     */
    public function calendars(): iterable {
        ++$this->requests;
        yield new Calendar('work', 'Работа');
    }

    /**
     * Вернуть календарь по ID.
     */
    public function calendar(string $id): Calendar {
        ++$this->requests;

        return new Calendar($id, 'Работа');
    }

    /**
     * Выдать события и посчитать обращения.
     */
    public function events(string $calendarId, Selection $selection): iterable {
        ++$this->requests;
        foreach ($this->events as $event) {
            ++$this->yieldedEvents;
            yield $event;
        }
    }
}

/**
 * Собрать событие с фиксированной датой для тестов выборки.
 *
 * @param list<string>|null $attendees
 */
function localEvent(string $id, string $title, ?array $attendees, string $start = '09:00', string $end = '11:00'): Event {
    return new Event($id, $title, new DateTimeImmutable("2026-05-13T$start:00Z"), new DateTimeImmutable("2026-05-13T$end:00Z"), attendees: $attendees);
}

<?php

namespace AiphraCore\CalDav;

use AiphraCore\CalDav\Calendar\CalendarCollection;
use AiphraCore\CalDav\Event\{EventReader, EventTimezone, EventWriter};
use AiphraCore\CalDav\WebDav\Connection;
use AiphraCore\Exceptions\{AiphraCoreException, ResourceNotFoundException};
use AiphraCore\Http\HttpClient;
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\{Event, EventMutationResult};
use AiphraCore\Queries\Selection;
use AiphraCore\Sources\Reader;
use Closure;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Драйвер CalDAV для календарных провайдеров.
 */
final class Client implements Reader {
    private readonly CalendarCollection $calendars;
    private readonly EventReader $events;
    private readonly EventWriter $writer;
    private ?EventTimezone $eventTimezone = null;

    /**
     * Подключить календари и операции с событиями.
     *
     * @param (Closure(string): string)|null $calendarUrl Преобразователь публичного ID календаря в URL.
     * @param (Closure(string): string)|null $calendarId Преобразователь URL календаря в публичный ID.
     */
    public function __construct(
        HttpClient $http,
        string $url,
        ?Closure $calendarUrl = null,
        ?Closure $calendarId = null,
        bool $conditionalCreate = true,
    ) {
        $connection = new Connection($http, $url);
        $this->calendars = new CalendarCollection($connection, $calendarUrl, $calendarId);
        $this->events = new EventReader($connection, $this->calendars);
        $this->writer = new EventWriter($connection, $this->calendars, $this->events, $conditionalCreate);
    }

    /**
     * Задать пояс отображения дат и выборки событий на весь день.
     */
    public function setTimezone(DateTimeZone|string|null $timezone): self {
        $this->eventTimezone = $timezone === null ? null : new EventTimezone($timezone);

        return $this;
    }

    /**
     * Вернуть календари подключённого аккаунта.
     *
     * @return iterable<Calendar>
     */
    public function calendars(): iterable {
        return $this->calendars->all();
    }

    /**
     * Прочитать календарь по публичному ID.
     */
    public function calendar(string $id): Calendar {
        return $this->calendars->get($id);
    }

    /**
     * Вернуть кандидатов для проверки фильтров ядром.
     *
     * @return iterable<Event>
     */
    public function events(string $calendarId, Selection $selection): iterable {
        foreach ($this->events->candidates($calendarId, $selection, $this->eventTimezone) as $candidate) {
            if ($candidate instanceof ResourceNotFoundException) {
                continue;
            }
            if ($candidate instanceof AiphraCoreException) {
                throw $candidate;
            }
            yield $candidate[0];
        }
    }

    /**
     * Создать событие в указанном календаре.
     */
    public function createEvent(
        string $calendarId,
        string $title,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        ?string $description = null,
        ?string $location = null,
        bool $allDay = false,
    ): Event {
        return $this->writer->create($calendarId, $this->eventTimezone, $title, $start, $end, $description, $location, $allDay);
    }

    /**
     * Изменить выбранные события.
     */
    public function updateEvents(
        string $calendarId,
        Selection $selection,
        ?string $title = null,
        ?DateTimeImmutable $start = null,
        ?DateTimeImmutable $end = null,
        ?string $description = null,
        ?string $location = null,
    ): EventMutationResult {
        return $this->writer->update($calendarId, $selection, $this->eventTimezone, $title, $start, $end, $description, $location);
    }

    /**
     * Удалить выбранные события.
     */
    public function deleteEvents(string $calendarId, Selection $selection): EventMutationResult {
        return $this->writer->delete($calendarId, $selection, $this->eventTimezone);
    }
}

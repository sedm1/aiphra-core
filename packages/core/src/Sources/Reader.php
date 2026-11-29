<?php

namespace AiphraCore\Sources;

use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\Event;
use AiphraCore\Queries\Selection;

/**
 * Общий контракт чтения календарей и событий для драйверов.
 */
interface Reader {
    /**
     * Вернуть календари подключённого аккаунта.
     *
     * @return iterable<Calendar>
     */
    public function calendars(): iterable;

    /**
     * Прочитать календарь по публичному ID.
     */
    public function calendar(string $id): Calendar;

    /**
     * Прочитать события с доступными серверными фильтрами.
     *
     * @return iterable<Event>
     */
    public function events(string $calendarId, Selection $selection): iterable;

}

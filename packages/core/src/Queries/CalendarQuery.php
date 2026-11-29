<?php

namespace AiphraCore\Queries;

use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Sources\Reader;

/**
 * Запрос списка календарей подключённого источника.
 *
 * @extends Query<Calendar>
 */
class CalendarQuery extends Query {
    /**
     * Связать запрос списка с драйвером чтения.
     */
    public function __construct(private readonly Reader $reader) {}

    /**
     * Прочитать календари для фильтрации.
     *
     * @return iterable<Calendar>
     */
    protected function fetch(Selection $selection): iterable {
        return $this->reader->calendars();
    }
}

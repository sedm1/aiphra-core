<?php

namespace AiphraCore\Sources;

use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Queries\EventQuery;

/**
 * Доступ к метаданным одного календаря и запросу его событий.
 *
 * @template-covariant TEvents of EventQuery<*>
 */
final readonly class CalendarReader {
    /**
     * Связать запрос событий с календарём и драйвером чтения.
     *
     * @param TEvents $events
     */
    public function __construct(
        private Reader $reader,
        private string $id,
        private EventQuery $events,
    ) {}

    /**
     * Прочитать метаданные календаря по его ID.
     */
    public function get(): Calendar {
        return $this->reader->calendar($this->id);
    }

    /**
     * Различить одноимённые календари разных подключений в текущем процессе.
     *
     * @internal
     */
    public function connectionKey(): string {
        return spl_object_id($this->reader) . ':' . $this->id;
    }

    /**
     * Подготовить запрос событий с операциями источника.
     *
     * @return TEvents
     */
    public function events(): EventQuery {
        return $this->events;
    }
}

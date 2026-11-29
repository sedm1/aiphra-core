<?php

namespace AiphraCore\Queries;

use AiphraCore\Objects\Events\Event;
use AiphraCore\Sources\Reader;

/**
 * Запрос событий одного календаря.
 *
 * @template TReader of Reader = Reader
 * @extends Query<Event>
 */
class EventQuery extends Query {
    /**
     * Привязать запрос к календарю.
     *
     * @param TReader $reader
     */
    public function __construct(protected readonly Reader $reader, protected readonly string $calendarId) {}

    /**
     * Передать выборку драйверу для серверной фильтрации.
     *
     * @return iterable<Event>
     */
    protected function fetch(Selection $selection): iterable {
        return $this->reader->events($this->calendarId, $selection);
    }
}

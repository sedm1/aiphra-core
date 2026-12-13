<?php

namespace AiphraCore\Sources;

use AiphraCore\Queries\{CalendarQuery, EditableEventQuery, EventQuery};

/**
 * Точка входа для запросов к календарям и событиям источника.
 *
 * @template TReader of Reader = Reader
 * @template TEvents of EventQuery<*> = EventQuery<TReader>
 */
class CalendarClient {
    /**
     * Подключить драйвер и выбрать класс запроса событий.
     *
     * @param TReader $reader
     * @param class-string<TEvents> $eventQuery Класс с конструктором из драйвера и ID календаря.
     */
    public function __construct(
        protected readonly Reader $reader,
        private readonly string $eventQuery = EventQuery::class,
    ) {}

    /**
     * Подключить поштучную запись событий с общими фильтрами и пагинацией.
     *
     * @return self<Reader&EventWriter, EditableEventQuery>
     */
    public static function editable(Reader&EventWriter $reader): self {
        return new self($reader, EditableEventQuery::class);
    }

    /**
     * Создать запрос списка календарей.
     */
    public function calendars(): CalendarQuery {
        return new CalendarQuery($this->reader);
    }

    /**
     * Открыть календарь по публичному ID.
     *
     * @return CalendarReader<TEvents>
     */
    public function calendar(string $id): CalendarReader {
        $events = new ($this->eventQuery)($this->reader, $id);

        return new CalendarReader($this->reader, $id, $events);
    }
}

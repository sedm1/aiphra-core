<?php

namespace AiphraCore\CalDav;

use AiphraCore\Queries\EventQuery;
use AiphraCore\Sources\CalendarClient;
use DateTimeZone;

/**
 * Общий клиент для провайдеров CalDAV.
 *
 * @template TEvents of EventQuery<Client> = EventQuery<Client>
 * @extends CalendarClient<Client, TEvents>
 */
abstract class CalendarProvider extends CalendarClient {
    /**
     * Задать пояс дат событий. Null сбрасывает настройку.
     */
    final public function setTimezone(DateTimeZone|string|null $timezone): static {
        $this->reader->setTimezone($timezone);

        return $this;
    }
}

<?php

namespace AiphraCore\Sources;

use AiphraCore\Objects\Events\{Event, EventData};

/**
 * Запись одного события. Драйвер проверяет права и версию выбранного ресурса.
 */
interface EventWriter {
    /**
     * Создать событие и вернуть его с идентификатором источника.
     */
    public function createEvent(string $calendarId, EventData $data): Event;

    /**
     * Записать подготовленные значения, сохранив специфичные поля источника.
     */
    public function updateEvent(string $calendarId, Event $current, EventData $data): Event;

    /**
     * Удалить выбранную версию события.
     */
    public function deleteEvent(string $calendarId, Event $current): void;
}

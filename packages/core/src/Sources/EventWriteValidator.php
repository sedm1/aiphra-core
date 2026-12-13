<?php

namespace AiphraCore\Sources;

use AiphraCore\Objects\Events\{Event, EventData};

/**
 * Необязательная проверка ограничений хранилища при построении плана.
 */
interface EventWriteValidator {
    /**
     * Отклонить неподдерживаемую операцию исключением Aiphra без записи в хранилище.
     */
    public function validateEvent(string $calendarId, ?Event $current, ?EventData $data): void;
}

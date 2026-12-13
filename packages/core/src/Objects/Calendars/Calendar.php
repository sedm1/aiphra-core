<?php

namespace AiphraCore\Objects\Calendars;

/**
 * Метаданные календаря.
 */
final readonly class Calendar {
    /**
     * Сохранить метаданные. Null в eventPermissions означает, что источник не сообщил права.
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $timezone = null,
        public ?EventPermissions $eventPermissions = null,
    ) {}
}

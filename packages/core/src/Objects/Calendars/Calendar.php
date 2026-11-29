<?php

namespace AiphraCore\Objects\Calendars;

/**
 * Метаданные календаря.
 */
final readonly class Calendar {
    /**
     * Сохранить метаданные, полученные от источника.
     */
    public function __construct(public string $id, public string $name, public ?string $timezone = null) {}
}

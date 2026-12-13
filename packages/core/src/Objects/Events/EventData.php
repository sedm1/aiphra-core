<?php

namespace AiphraCore\Objects\Events;

use AiphraCore\Exceptions\ValidationException;
use DateTimeImmutable;

/**
 * Полный набор переносимых полей события для записи в источник.
 */
final readonly class EventData {
    public ?string $location;

    /**
     * Проверить заголовок и границы события. У события на весь день конец исключён.
     */
    public function __construct(
        public string $title,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public bool $allDay = false,
        public string $description = '',
        ?string $location = null,
    ) {
        $this->location = $location === '' ? null : $location;
        if (trim($title) === '') {
            throw new ValidationException('Event title cannot be empty.');
        }
        if ($end < $start) {
            throw new ValidationException('An event cannot end before it starts.');
        }
        if ($allDay && ($start->format('His.u') !== '000000.000000' || $end->format('His.u') !== '000000.000000'
            || $end->format('Y-m-d') <= $start->format('Y-m-d'))) {
            throw new ValidationException('An all-day event requires two midnights on distinct, ordered dates.');
        }
    }
}

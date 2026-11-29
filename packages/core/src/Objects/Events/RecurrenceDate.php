<?php

namespace AiphraCore\Objects\Events;

use AiphraCore\Exceptions\ValidationException;
use DateTimeImmutable;

/**
 * Дополнительная дата повторения с необязательным собственным концом.
 */
final readonly class RecurrenceDate {
    /**
     * Задать дату или период с концом позже начала.
     */
    public function __construct(public DateTimeImmutable $start, public ?DateTimeImmutable $end = null) {
        if ($end !== null && $end <= $start) {
            throw new ValidationException('A recurrence period must end after it starts.');
        }
    }
}

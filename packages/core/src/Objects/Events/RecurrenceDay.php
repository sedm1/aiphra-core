<?php

namespace AiphraCore\Objects\Events;

use AiphraCore\Enums\Weekday;
use AiphraCore\Exceptions\ValidationException;

/**
 * День недели в правиле повторения с необязательным порядковым номером.
 */
final readonly class RecurrenceDay {
    /**
     * Проверить номер дня. Отрицательный номер отсчитывается с конца.
     */
    public function __construct(public Weekday $weekday, public ?int $ordinal = null) {
        if ($ordinal !== null && ($ordinal === 0 || $ordinal < -53 || $ordinal > 53)) {
            throw new ValidationException('The recurrence weekday ordinal must be between -53 and 53 and cannot be zero.');
        }
    }
}

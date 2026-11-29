<?php

namespace AiphraCore\Objects\Events;

use AiphraCore\Enums\{RecurrenceFrequency, Weekday};
use AiphraCore\Exceptions\ValidationException;
use DateTimeImmutable;

/**
 * Описание правила серии, дополнительных дат и исключений.
 */
final readonly class Recurrence {
    public ?int $interval;
    public ?Weekday $weekStart;

    /**
     * Задать правило. При указанной частоте применить значения по умолчанию.
     *
     * @param list<RecurrenceDay> $byDay
     * @param list<int> $bySecond
     * @param list<int> $byMinute
     * @param list<int> $byHour
     * @param list<int> $byMonthDay
     * @param list<int> $byYearDay
     * @param list<int> $byWeekNumber
     * @param list<int> $byMonth
     * @param list<int> $bySetPosition
     * @param list<RecurrenceDate> $additionalDates
     * @param list<DateTimeImmutable> $excludedDates
     */
    public function __construct(
        public DateTimeImmutable $start,
        public ?RecurrenceFrequency $frequency = null,
        ?int $interval = null,
        public ?int $count = null,
        public ?DateTimeImmutable $until = null,
        ?Weekday $weekStart = null,
        public array $byDay = [],
        public array $bySecond = [],
        public array $byMinute = [],
        public array $byHour = [],
        public array $byMonthDay = [],
        public array $byYearDay = [],
        public array $byWeekNumber = [],
        public array $byMonth = [],
        public array $bySetPosition = [],
        public array $additionalDates = [],
        public array $excludedDates = [],
    ) {
        if (($interval !== null && $interval < 1) || ($count !== null && $count < 1)) {
            throw new ValidationException('Recurrence interval and count must be positive.');
        }
        $this->interval = $interval ?? ($frequency === null ? null : 1);
        $this->weekStart = $weekStart ?? ($frequency === null ? null : Weekday::Monday);
    }
}

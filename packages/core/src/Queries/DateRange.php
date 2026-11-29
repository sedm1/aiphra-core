<?php

namespace AiphraCore\Queries;

use AiphraCore\Exceptions\ValidationException;
use DateTimeImmutable;

/**
 * Полуоткрытый период. Начальная граница включена, конечная исключена.
 */
final readonly class DateRange {
    /**
     * Задать период с концом позже начала.
     */
    public function __construct(public DateTimeImmutable $from, public DateTimeImmutable $to) {
        if ($from >= $to) {
            throw new ValidationException('A date range must end after it starts.');
        }
    }

    /**
     * Проверить попадание момента в период.
     */
    public function contains(DateTimeImmutable $point): bool {
        return $point >= $this->from && $point < $this->to;
    }

    /**
     * Проверить пересечение. Равные границы задают один момент.
     */
    public function overlaps(DateTimeImmutable $start, DateTimeImmutable $end): bool {
        return $start == $end ? $this->contains($start) : ($start < $this->to && $end > $this->from);
    }

    /**
     * Найти общий период от первого начала до последнего конца.
     *
     * @param list<self> $ranges
     */
    public static function cover(array $ranges): ?self {
        if ($ranges === []) {
            return null;
        }
        $from = $ranges[0]->from;
        $to = $ranges[0]->to;
        foreach ($ranges as $range) {
            $from = min($from, $range->from);
            $to = max($to, $range->to);
        }

        return new self($from, $to);
    }

    /**
     * Объединить пересекающиеся и смежные периоды.
     *
     * @param list<self> $ranges
     * @return list<self>
     */
    public static function merge(array $ranges): array {
        usort($ranges, static fn (self $left, self $right): int => $left->from <=> $right->from);
        $merged = [];
        foreach ($ranges as $range) {
            $last = array_key_last($merged);
            if ($last !== null && $range->from <= $merged[$last]->to) {
                $merged[$last] = new self($merged[$last]->from, max($merged[$last]->to, $range->to));
            } else {
                $merged[] = $range;
            }
        }

        return $merged;
    }
}

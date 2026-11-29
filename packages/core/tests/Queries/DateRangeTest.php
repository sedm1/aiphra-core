<?php

use AiphraCore\Queries\DateRange;

return [
    'Начало периода включено, конец исключён' => static function (): void {
        $date = new DateTimeImmutable('2026-05-13T09:00:00Z');
        $to = $date->modify('+1 second');
        $range = new DateRange($date, $to);
        same(true, $range->overlaps($date, $date));
        same(false, $range->overlaps($to, $to));
    },
];

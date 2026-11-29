<?php

namespace AiphraCore\Enums;

/**
 * Единица интервала повторения.
 */
enum RecurrenceFrequency: string {
    /**
     * Шаг в секундах.
     */
    case Secondly = 'SECONDLY';

    /**
     * Шаг в минутах.
     */
    case Minutely = 'MINUTELY';

    /**
     * Шаг в часах.
     */
    case Hourly = 'HOURLY';

    /**
     * Шаг в календарных днях.
     */
    case Daily = 'DAILY';

    /**
     * Шаг в неделях.
     */
    case Weekly = 'WEEKLY';

    /**
     * Шаг в календарных месяцах.
     */
    case Monthly = 'MONTHLY';

    /**
     * Шаг в календарных годах.
     */
    case Yearly = 'YEARLY';
}

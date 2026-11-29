<?php

namespace AiphraCore\Enums;

/**
 * Дни недели для правила повторения.
 */
enum Weekday: string {
    /**
     * Понедельник.
     */
    case Monday = 'MO';

    /**
     * Вторник.
     */
    case Tuesday = 'TU';

    /**
     * Среда.
     */
    case Wednesday = 'WE';

    /**
     * Четверг.
     */
    case Thursday = 'TH';

    /**
     * Пятница.
     */
    case Friday = 'FR';

    /**
     * Суббота.
     */
    case Saturday = 'SA';

    /**
     * Воскресенье.
     */
    case Sunday = 'SU';
}

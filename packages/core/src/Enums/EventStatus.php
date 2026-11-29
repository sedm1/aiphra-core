<?php

namespace AiphraCore\Enums;

/**
 * Статус события.
 */
enum EventStatus: string {
    /**
     * Подтверждённое событие.
     */
    case Confirmed = 'CONFIRMED';

    /**
     * Предварительно запланированное событие.
     */
    case Tentative = 'TENTATIVE';

    /**
     * Отменённое событие.
     */
    case Cancelled = 'CANCELLED';
}

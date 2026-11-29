<?php

use AiphraCore\Exceptions\ValidationException;
use AiphraCore\Objects\Events\Event;

return [
    'Конец события может совпадать с началом' => static function (): void {
        $date = new DateTimeImmutable('2026-05-13T09:00:00Z');
        $event = new Event('event', '', $date, $date);
        same($date, $event->end);
    },
    'Конец события не может быть раньше начала' => static function (): void {
        $date = new DateTimeImmutable('2026-05-13T09:00:00Z');
        raises(ValidationException::class, fn () => new Event('event', '', $date, $date->modify('-1 second')));
    },
    'Описание события по умолчанию пустое' => static function (): void {
        $date = new DateTimeImmutable('2026-05-13T09:00:00Z');
        same('', (new Event('event', '', $date, $date))->description);
    },
];

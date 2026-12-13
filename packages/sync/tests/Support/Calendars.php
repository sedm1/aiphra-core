<?php

use AiphraCore\Objects\Events\Event;
use AiphraCore\Sources\CalendarClient;
use AiphraCore\Sync\Synchronizer;

require_once dirname(__DIR__, 4) . '/tests/Support/MemoryDriver.php';

/**
 * Создать одиночное событие с фиксированными границами.
 */
function syncEvent(string $title, string $description = '', ?string $id = null): Event {
    $start = new DateTimeImmutable('2026-05-13T10:00:00Z');

    return new Event($id ?? $title, $title, $start, $start->modify('+1 hour'), description: $description);
}

/**
 * Собрать группу с явно указанными календарями для чтения.
 *
 * @param list<string> $readOnly
 */
function syncGroup(MemoryDriver $driver, array $readOnly = [], bool $strict = false): Synchronizer {
    $reader = new CalendarClient($driver);
    $writer = CalendarClient::editable($driver);
    $group = [];
    foreach (array_keys($driver->items) as $name) {
        $group[$name] = (in_array($name, $readOnly, true) ? $reader : $writer)->calendar($name);
    }

    return new Synchronizer($group, requireKnownPermissions: $strict);
}

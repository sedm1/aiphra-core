<?php

use AiphraCore\Sources\CalendarClient;
use AiphraCore\Sync\{Action, Synchronizer};
use Example\Calendar\MemoryDriver;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/memory/MemoryDriver.php';

// Одинаковые буквы обозначают одну и ту же встречу в разных календарях.
$schedule = [
    'work' => ['A', 'B', 'C'],
    'home' => ['A', 'C', 'D'],
    'study' => ['B', 'C'],
    'team' => ['A', 'D'],
    'archive' => [],
];
$driver = new MemoryDriver(array_keys($schedule));
$client = CalendarClient::editable($driver);
$start = new DateTimeImmutable('tomorrow 10:00', new DateTimeZone('UTC'));
$calendars = [];
foreach ($schedule as $name => $titles) {
    $calendar = $client->calendar($name);
    $calendars[$name] = $calendar;
    foreach ($titles as $title) {
        $calendar->events()->set([
            'title' => $title,
            'start' => $start,
            'end' => $start->modify('+30 minutes'),
        ])->add();
    }
}

$sync = new Synchronizer($calendars, requireKnownPermissions: true);
$plan = $sync->merge();
if (!$plan->canApply()) {
    throw new RuntimeException($plan->issues[0]->problem->value);
}
printf("Запланировано %d добавлений\n", $plan->count(Action::Create));

$result = $sync->apply($plan);
if (!$result->successful()) {
    throw new RuntimeException($result->issues[0]->problem->value);
}
printf("Добавлено %d событий\n", count($result->succeeded));

foreach ($calendars as $calendar) {
    $titles = array_column($calendar->events()->get(), 'title');
    sort($titles);
    if ($titles !== ['A', 'B', 'C', 'D']) {
        throw new RuntimeException('Объединение не завершено.');
    }
}
if ($sync->merge()->minimum() !== 0) {
    throw new RuntimeException('Повторный расчёт должен вернуть пустой план.');
}
echo "При повторном объединении изменений нет\n";

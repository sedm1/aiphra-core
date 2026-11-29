<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Sources\CalendarClient;

require_once __DIR__ . '/../Support/LocalSource.php';

return [
    'Запрос к источнику выполняется при вызове get()' => static function (): void {
        $source = new LocalReadSource([localEvent('event', 'Встреча', [])]);
        $client = new CalendarClient($source);
        $calendars = $client->calendars();
        $calendar = $client->calendar('work');
        $events = $calendar->events();
        $event = $events->setFilters(new Filter(LocalField::Id, Operator::Equals, ['event']));
        same(0, $source->requests);
        same('work', $calendars->get()[0]->id);
        same('Работа', $calendar->get()->name);
        same('Встреча', $events->get()[0]->title);
        same('event', $event->get()[0]->id);
    },
    'Запросы ядра предоставляют только чтение' => static function (): void {
        $client = new CalendarClient(new LocalReadSource([]));
        same(false, method_exists($client->calendars(), 'add'));
        $events = $client->calendar('work')->events();
        foreach (['add', 'edit', 'del'] as $method) {
            same(false, method_exists($events, $method));
        }
    },
];

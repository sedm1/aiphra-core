<?php

use AiphraCore\Objects\Events\Event;
use AiphraCore\Sources\CalendarClient;
use AiphraCore\Sync\{Action, Difference, Problem, Synchronizer};

require_once __DIR__ . '/../Support/Calendars.php';

return [
    'Объединить пять календарей за десять добавлений, при повторе за ноль' => static function (): void {
        $items = [];
        foreach (['one' => 'ABC', 'two' => 'ACD', 'three' => 'BC', 'four' => 'AD', 'five' => ''] as $name => $letters) {
            $items[$name] = array_map(syncEvent(...), str_split($letters));
        }
        $driver = new MemoryDriver($items);
        $sync = syncGroup($driver);
        same(4, count($sync->diff()->missingIn('five')));
        $plan = $sync->merge();
        same(10, $plan->minimum());
        same(10, $plan->count(Action::Create));
        same(0, $driver->writes);
        $result = $sync->apply($plan);
        same(true, $result->successful());
        same(10, count($result->succeeded));
        same(10, $driver->writes);
        foreach ($driver->items as $events) {
            $titles = array_column($events, 'title');
            sort($titles);
            same(['A', 'B', 'C', 'D'], $titles);
        }
        same(0, $sync->merge()->minimum());
        same(Problem::StalePlan, $sync->apply($plan)->issues[0]->problem);
        same(10, $driver->writes);
    },
    'Импорт копирует только источник, объединение учитывает всех, пропажа восстанавливается' => static function (): void {
        $driver = new MemoryDriver(['a' => [syncEvent('A')], 'b' => [syncEvent('B')], 'c' => []]);
        $sync = syncGroup($driver, ['a']);
        $import = $sync->import('a', ['b', 'c']);
        same(2, $import->minimum());
        same(true, $sync->apply($import)->successful());
        same(['A'], array_column($driver->items['c'], 'title'));
        same(0, $sync->import('a', 'c')->minimum());
        $driver->items['c'] = [];
        $merge = $sync->merge(into: ['c']);
        same(2, $merge->minimum());
        same(true, $sync->apply($merge)->successful());
        same(['A', 'B'], array_column($driver->items['c'], 'title'));
        same(1, count($driver->items['a']));
    },
    'Равные моменты в разных поясах совпадают, у событий на весь день важны даты' => static function (): void {
        $time = syncEvent('Встреча');
        $local = $time->start->setTimezone(new DateTimeZone('Asia/Tokyo'));
        $other = new Event('2', $time->title, $local, $local->modify('+1 hour'));
        $first = new DateTimeImmutable('2026-05-13T00:00:00+09:00');
        $second = new DateTimeImmutable('2026-05-13T00:00:00-03:00');
        $day = new Event('d', 'Отпуск', $first, $first->modify('+2 days'), true);
        $copy = new Event('d2', 'Отпуск', $second, $second->modify('+2 days'), true);
        $driver = new MemoryDriver(['a' => [$time, $day], 'b' => [$copy, $other]]);
        $sync = syncGroup($driver);
        same(0, $sync->merge()->minimum());
        same(0, $sync->mirror('a', 'b')->minimum());
        $driver->items['a'][0] = syncEvent('Другое название', id: $time->id);
        same(2, $sync->merge()->minimum());
        $driver->items['a'][0] = new Event('3', $time->title, $local, $local->modify('+61 minutes'));
        same(2, $sync->merge()->minimum());
    },
    'Зеркало меняет только отличающиеся ключи, удаление требует явного согласия' => static function (): void {
        $driver = new MemoryDriver([
            'a' => [syncEvent('A', 'новое'), syncEvent('B'), syncEvent('D')],
            'b' => [syncEvent('C'), syncEvent('A', 'старое', 'local'), syncEvent('D')],
            'other' => [],
        ]);
        $driver->unavailable = 'other';
        $sync = syncGroup($driver, ['a']);
        $plan = $sync->mirror('a', 'b');
        same(3, $plan->minimum());
        same(1, $plan->count(Action::Update));
        same(1, $plan->count(Action::Create));
        same(Action::Delete, $plan->operations[2]->action);
        same(Problem::DeleteConfirmation, $sync->apply($plan)->issues[0]->problem);
        same(0, $driver->writes);
        same(true, $sync->apply($plan, allowDeletes: true)->successful());
        same(3, $driver->writes);
        same('local', $driver->items['b'][0]->id);
        same('новое', $driver->items['b'][0]->description);
        same(0, $sync->mirror('a', 'b')->minimum());
    },
    'Выбирать одну версию только по явной стратегии, при равенстве сообщать конфликт' => static function (): void {
        $driver = new MemoryDriver(['a' => [syncEvent('A', 'первый')], 'b' => [syncEvent('A', 'второй')], 'c' => []]);
        $sync = syncGroup($driver);
        same(1, $sync->merge()->minimum());
        $tie = $sync->merge(unify: Difference::majority(...));
        same(Problem::Conflict, $tie->issues[0]->problem);
        same(null, $tie->minimum());
        $driver->items['c'] = [syncEvent('A', 'второй')];
        $plan = $sync->merge(unify: Difference::majority(...));
        same(1, $plan->minimum());
        same(true, $sync->apply($plan)->successful());
        same('второй', $driver->items['a'][0]->description);
        same(0, $sync->merge(unify: Difference::majority(...))->minimum());
    },
    'Потребитель может сопоставить события по собственному устойчивому ключу' => static function (): void {
        $driver = new MemoryDriver(['a' => [syncEvent('A', 'key')], 'b' => [syncEvent('B', 'key')]]);
        $client = CalendarClient::editable($driver);
        $sync = new Synchronizer(['a' => $client->calendar('a'), 'b' => $client->calendar('b')],
            key: static fn (Event $event): string => $event->description);
        $plan = $sync->mirror('a', 'b');
        same(1, $plan->count(Action::Update));
        same(true, $sync->apply($plan)->successful());
        same(0, $sync->mirror('a', 'b')->minimum());
    },
];

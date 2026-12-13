<?php

use AiphraCore\Enums\EventStatus;
use AiphraCore\Exceptions\InvalidConfigurationException;
use AiphraCore\Objects\Calendars\EventPermissions;
use AiphraCore\Objects\Events\{Event, RecurrentEvent};
use AiphraCore\Sources\CalendarClient;
use AiphraCore\Sync\{Problem, Synchronizer};

require_once __DIR__ . '/../Support/Calendars.php';

return [
    'Проверить участников и получателей до запросов' => static function (): void {
        $driver = new MemoryDriver(['a' => [], 'b' => []]);
        $client = new CalendarClient($driver);
        raises(InvalidConfigurationException::class, fn () => new Synchronizer(['a' => $client->calendar('a')]));
        raises(InvalidConfigurationException::class, fn () => new Synchronizer(['a' => $client->calendar('a'), 'b' => $client->calendar('a')]));
        $sync = syncGroup($driver);
        raises(InvalidConfigurationException::class, fn () => $sync->merge(into: []));
        raises(InvalidConfigurationException::class, fn () => $sync->merge(into: ['b', 'b']));
        raises(InvalidConfigurationException::class, fn () => $sync->mirror('a', 'a'));
        raises(InvalidConfigurationException::class, fn () => $sync->import('a', 'missing'));
        same(0, $driver->reads);
    },
    'Календарь только для чтения разрешён как источник, но блокирует требуемую запись во всей группе' => static function (): void {
        $driver = new MemoryDriver(['source' => [syncEvent('A')], 'before' => [], 'locked' => []]);
        $sync = syncGroup($driver, ['source', 'locked']);
        $plan = $sync->merge();
        same(false, $plan->canApply());
        same(null, $plan->minimum());
        same(Problem::ReadOnly, $plan->issues[0]->problem);
        same('locked', $plan->issues[0]->calendar);
        same(2, $sync->apply($plan)->skipped);
        same(0, $driver->writes);
        $import = $sync->merge(into: ['before']);
        same(true, $sync->apply($import)->successful());
        same(1, $driver->writes);
        same(0, $sync->import('before', 'source')->minimum());
    },
    'Различить право на создание, замену и удаление, а также неизвестные права' => static function (): void {
        $driver = new MemoryDriver(['a' => [syncEvent('A'), syncEvent('B')], 'b' => [syncEvent('B', 'old'), syncEvent('Z')]]);
        $sync = syncGroup($driver, strict: true);
        same(Problem::UnknownPermissions, $sync->import('a', 'b')->issues[0]->problem);
        $driver->permissions['b'] = new EventPermissions(true, false, false);
        $plan = $sync->mirror('a', 'b');
        same([Problem::Forbidden, Problem::Forbidden], array_column($plan->issues, 'problem'));
        same([1, 2], array_column($plan->issues, 'operation'));
        same(3, $sync->apply($plan, true)->skipped);
        $allowed = $sync->import('a', 'b');
        same(1, $allowed->minimum());
        $driver->permissions['b'] = new EventPermissions(false, false, false);
        same(Problem::Forbidden, $sync->apply($allowed)->issues[0]->problem);
        same(0, $driver->writes);
    },
    'Не считать отказ чтения пустым источником даже в зеркале с подтверждением' => static function (): void {
        $driver = new MemoryDriver(['a' => [], 'b' => [syncEvent('A')]]);
        $sync = syncGroup($driver);
        $prepared = $sync->mirror('a', 'b');
        $driver->unavailable = 'a';
        $blocked = $sync->mirror('a', 'b');
        same(Problem::ReadFailed, $blocked->issues[0]->problem);
        same(0, count($blocked));
        same(false, $sync->apply($blocked, true)->successful());
        same(false, $sync->apply($prepared, true)->successful());
        same(0, $driver->writes);
    },
    'При повторе ключа или ID не выполнять неоднозначный план' => static function (): void {
        $driver = new MemoryDriver(['a' => [syncEvent('A'), syncEvent('A', id: '2')], 'b' => []]);
        $sync = syncGroup($driver);
        same(Problem::Duplicate, $sync->merge()->issues[0]->problem);
        $driver->items['a'][1] = syncEvent('B', id: 'A');
        same(Problem::Duplicate, $sync->mirror('a', 'b')->issues[0]->problem);
        same(0, $driver->writes);
    },
    'Проверить изменение данных и принадлежность плана до первой записи' => static function (): void {
        $driver = new MemoryDriver(['a' => [syncEvent('A')], 'b' => [], 'c' => []]);
        $sync = syncGroup($driver);
        $plan = $sync->merge();
        same(Problem::StalePlan, syncGroup($driver)->apply($plan)->issues[0]->problem);
        $driver->items['c'][] = syncEvent('A');
        same(Problem::StalePlan, $sync->apply($plan)->issues[0]->problem);
        same(0, $driver->writes);
        $plan = $sync->merge();
        $driver->items['a'][0] = syncEvent('A', 'Изменено');
        same(Problem::StalePlan, $sync->apply($plan)->issues[0]->problem);
        same(0, $driver->writes);
    },
    'Заблокировать перенос, который потеряет серию, участников или статус' => static function (): void {
        $event = syncEvent('A');
        $driver = new MemoryDriver(['source' => [
            $event,
            new RecurrentEvent('r', 'Серия', $event->start, $event->end, 'r', null),
            new Event('g', 'Гости', $event->start, $event->end, attendees: ['person@example.test']),
            new Event('c', 'Отмена', $event->start, $event->end, status: EventStatus::Cancelled),
        ], 'target' => []]);
        $sync = syncGroup($driver);
        $plan = $sync->merge();
        same([Problem::Unsupported, Problem::Unsupported, Problem::Unsupported], array_column($plan->issues, 'problem'));
        same(4, $sync->apply($plan)->skipped);
        same(0, $driver->writes);
    },
    'Применить условие ко всем копиям ключа и не удалить исключённую запись в зеркале' => static function (): void {
        $event = syncEvent('Встреча');
        $invitation = new Event('g', $event->title, $event->start, $event->end, attendees: ['person@example.test']);
        $driver = new MemoryDriver(['a' => [syncEvent('A'), $invitation], 'b' => [$event]]);
        $client = CalendarClient::editable($driver);
        $sync = new Synchronizer(['a' => $client->calendar('a'), 'b' => $client->calendar('b')],
            include: static fn (array $copies): bool => array_all($copies, static fn (Event $item): bool => !$item->attendees));
        $plan = $sync->mirror('a', 'b');
        same(1, $plan->minimum());
        same(true, $sync->apply($plan)->successful());
        same(['Встреча', 'A'], array_column($driver->items['b'], 'title'));
    },
    'При отказе во время записи вернуть подтверждения, ошибку и пропущенные операции' => static function (): void {
        $driver = new MemoryDriver(['a' => [syncEvent('A')], 'one' => [], 'two' => [], 'three' => [syncEvent('B')]]);
        $driver->failOn = 'two';
        $sync = syncGroup($driver);
        $plan = $sync->mirror('a', ['one', 'two', 'three']);
        $result = $sync->apply($plan, true);
        same(false, $result->successful());
        same(1, count($result->succeeded));
        same(Problem::WriteFailed, $result->issues[0]->problem);
        same('two', $result->issues[0]->calendar);
        same(2, $result->skipped);
        same(['B'], array_column($driver->items['three'], 'title'));
        same(Problem::StalePlan, $sync->apply($plan, true)->issues[0]->problem);
        $driver->failOn = null;
        same(3, $sync->mirror('a', ['one', 'two', 'three'])->minimum());
    },
];

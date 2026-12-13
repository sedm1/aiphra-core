<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\{ProviderException, ValidationException};
use AiphraCore\Filters\Filter;
use AiphraCore\Sources\CalendarClient;

require_once __DIR__ . '/../Support/LocalSource.php';
require_once __DIR__ . '/../../../../tests/Support/MemoryDriver.php';

return [
    'Запись включается явно, пустая правка оставляет версию без изменений' => static function (): void {
        $driver = new MemoryDriver(['work' => []]);
        same(false, method_exists((new CalendarClient($driver))->calendar('work')->events(), 'add'));
        $events = CalendarClient::editable($driver)->calendar('work')->events();
        $start = new DateTimeImmutable('2026-05-13T10:00:00Z');
        $item = $events->set(['title' => 'Звонок', 'start' => $start, 'end' => $start, 'location' => 'Дом'])->add();
        $selected = $events->setFilters(new Filter('id', Operator::Equals, [$item->id]));
        same($item, $selected->set(['title' => null])->edit()->succeeded[$item->id]);
        same(1, $driver->writes);
        $after = $selected->set(['location' => '', 'description' => 'Текст'])->edit()->succeeded[$item->id];
        same(null, $after->location);
        same('Звонок', $after->title);
        same('Текст', $after->description);
        same($after, $selected->del()->succeeded[$item->id]);
        same([], $events->get());
    },
    'Проверка полей, границ и выборки выполняется до обращения к источнику' => static function (): void {
        $driver = new MemoryDriver(['work' => []]);
        $events = CalendarClient::editable($driver)->calendar('work')->events();
        $date = new DateTimeImmutable('2026-05-13T00:00:00Z');
        $fields = ['title' => 'День', 'start' => $date, 'end' => $date->modify('+1 day')];
        foreach ([['title' => 1], ['title' => ' '], ['start' => 'yesterday'], ['end' => $date->modify('-1 day')],
            ['allDay' => 0], ['start' => $date->modify('+1 hour'), 'allDay' => true], ['unknown' => null]] as $bad) {
            raises(ValidationException::class, fn () => $events->set($bad + $fields)->add());
        }
        raises(ValidationException::class, fn () => $events->add());
        raises(ValidationException::class, fn () => $events->limit(1)->set(['id' => 'other'])->edit());
        raises(ValidationException::class, fn () => $events->del());
        same([], $events->limit(0)->del()->succeeded);
        same(0, $driver->reads);
        same(0, $driver->writes);
    },
    'Проверить фильтры, страницу, дубли и частичный отказ по ID' => static function (): void {
        $first = localEvent('first', 'A', []);
        $second = localEvent('second', 'A', []);
        $last = localEvent('last', 'A', [], '10:00');
        $driver = new MemoryDriver(['work' => [localEvent('other', 'B', []), $first, $second, $second, $last]]);
        $page = CalendarClient::editable($driver)->calendar('work')->events()
            ->setFilters(new Filter('title', Operator::Equals, ['A']))->offset(1)->limit(3);
        $result = $page->set(['end' => $first->start])->edit();
        same(['second'], array_keys($result->succeeded));
        same(ValidationException::class, $result->failed['last']::class);
        same(1, $driver->writes);
        same(1, $driver->reads);
        $driver->failOn = 'second';
        $result = $page->del();
        same(ProviderException::class, $result->failed['second']::class);
        same(['last'], array_keys($result->succeeded));
        same(3, $driver->writes);
    },
];

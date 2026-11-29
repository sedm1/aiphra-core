<?php

use AiphraCore\CalDav\Field\CalendarField;
use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\ProviderResponseException;
use AiphraCore\Filters\Filter;
use AiphraCore\Providers\CalDav\Provider;

require_once __DIR__ . '/../Support/Discovery.php';

return [
    'Поиск находит пользователя и папку календарей' => static function (): void {
        $http = new FakeHttp();
        expectCalendarDiscovery($http);
        $query = (new Provider('https://dav.test/', $http))->calendars();
        same([], $query->limit(0)->get());
        $calendars = $query->setFilters(new Filter(CalendarField::Name, Operator::Contains, ['Работа']))->limit(1)->get();
        same('https://dav.test/home/work/', $calendars[0]->id);
        same('Работа & встречи', $calendars[0]->name);
        $http->done();
    },
    'Поиск разрешает ссылки и убирает дубли календарей' => static function (): void {
        $calendar = '<d:resourcetype><c:calendar/></d:resourcetype><d:displayname>Work</d:displayname>';
        $http = (new FakeHttp())
            ->expect('PROPFIND', 'https://dav.test/', multi(entry('/', '<c:calendar-home-set><d:href>/home</d:href></c:calendar-home-set>')), '0')
            ->expect('PROPFIND', 'https://dav.test/home', multi(entry('work', $calendar) . entry('/home/work/', $calendar)), '1')
            ->expect('PROPFIND', 'https://dav.test/home/work', multi(entry('/home/work/', $calendar)), '0');
        $provider = new Provider('https://dav.test/', $http);
        $calendars = $provider->calendars()->get();
        same(['https://dav.test/home/work'], array_column($calendars, 'id'));
        same($calendars[0]->id, $provider->calendar($calendars[0]->id)->get()->id);
        $http->done();
    },
    'Пустая ссылка останавливает поиск календарей' => static function (): void {
        $http = (new FakeHttp())->expect('PROPFIND', 'https://dav.test/users/me', multi(entry(
            '/users/me', '<c:calendar-home-set><d:href/></c:calendar-home-set>',
        )), '0');
        $provider = new Provider('https://dav.test/users/me', $http);
        raises(ProviderResponseException::class, fn () => $provider->calendars()->get());
        $http->done();
    },
];

<?php

use AiphraCore\Http\Response;
use AiphraCore\Objects\Events\Event;
use AiphraCore\Providers\CalDav\Provider as CalDav;
use AiphraCore\Providers\GoogleCalendar\Provider as Google;
use AiphraCore\Providers\YandexCalendar\Provider as Yandex;
use AiphraCore\Sources\CalendarClient;
use AiphraCore\Sync\{Problem, Synchronizer};

require_once dirname(__DIR__, 3) . '/packages/google/tests/Support/OAuth.php';
require_once dirname(__DIR__, 3) . '/packages/sync/tests/Support/Calendars.php';

/**
 * Описать чтение метаданных и полного снимка одного календаря CalDAV.
 */
function expectSyncSnapshot(FakeHttp $http, string $url, string $privilege, string $entries = ''): void {
    $properties = '<d:resourcetype><c:calendar/></d:resourcetype><d:displayname>Работа</d:displayname>'
        . '<d:current-user-privilege-set><d:privilege><d:' . $privilege . '/></d:privilege></d:current-user-privilege-set>';
    $http->expect('PROPFIND', $url, static function (array $headers, string $body) use ($url, $properties): Response {
        same(true, str_contains($body, 'current-user-privilege-set'));

        return multi(entry($url, $properties));
    }, '0')->expect('REPORT', $url, multi($entries), '1');
}

return [
    'Прочитать Google и одной операцией на каждого получателя перенести встречу в Яндекс и Local' => static function (): void {
        $http = expectGoogleToken(new FakeHttp());
        $google = new Google(googleCredentials(), 'me@example.test', $http);
        $yandex = new Yandex('me@yandex.ru', 'app-password', $http);
        $source = GOOGLE_DAV . 'work/events';
        $target = 'https://caldav.yandex.ru/calendars/me/home/';
        $event = eventEntry($source . '/google.ics', eventIcs('Пример', extra: "LOCATION:Зал\r\nDESCRIPTION:Текст\r\n"));
        $driver = new MemoryDriver(['local' => []]);
        $sync = new Synchronizer([
            'g' => $google->calendar('work'),
            'y' => $yandex->calendar($target),
            'l' => CalendarClient::editable($driver)->calendar('local'),
        ]);
        for ($read = 0; $read < 2; ++$read) {
            expectSyncSnapshot($http, $source, 'read', $event);
            expectSyncSnapshot($http, $target, 'bind');
        }
        $http->expect('PUT', $target, static function (array $headers, string $body): Response {
            same('*', $headers['If-None-Match']);
            same(true, str_contains($body, 'SUMMARY:Пример'));
            same(true, str_contains($body, 'LOCATION:Зал'));
            same(true, str_contains($body, 'DESCRIPTION:Текст'));

            return new Response(201);
        }, matchPrefix: true);
        $plan = $sync->merge();
        same(2, $plan->minimum());
        same(true, $sync->apply($plan)->successful());
        same('Пример', $driver->items['local'][0]->title);
        same('Зал', $driver->items['local'][0]->location);
        expectSyncSnapshot($http, $source, 'read', $event);
        expectSyncSnapshot($http, $target, 'bind', eventEntry($target . 'y.ics', eventIcs('Пример')));
        same(0, $sync->merge()->minimum());
        $http->done();
    },
    'Определить права коллекции и запрет записи публичного провайдера CalDAV до любого PUT' => static function (): void {
        $http = new FakeHttp();
        $target = 'https://caldav.yandex.ru/calendars/me/work/';
        $other = 'https://dav.test/work/';
        $driver = new MemoryDriver(['a' => [syncEvent('A')], 'b' => []]);
        $client = CalendarClient::editable($driver);
        $sync = new Synchronizer([
            'a' => $client->calendar('a'),
            'b' => $client->calendar('b'),
            'subscription' => (new Yandex('me@yandex.ru', 'password', $http))->calendar($target),
            'dav' => (new CalDav('https://dav.test/', $http))->calendar($other),
        ]);
        expectSyncSnapshot($http, $target, 'read');
        expectSyncSnapshot($http, $other, 'all');
        $plan = $sync->merge();
        same([Problem::Forbidden, Problem::ReadOnly], array_column($plan->issues, 'problem'));
        same(['subscription', 'dav'], array_column($plan->issues, 'calendar'));
        same(false, $sync->apply($plan)->successful());
        same(0, $driver->writes);
        $http->done();
    },
    'До записи отклонить неподдерживаемые точность и длительность CalDAV' => static function (): void {
        $http = new FakeHttp();
        $target = 'https://caldav.yandex.ru/calendars/me/work/';
        $date = new DateTimeImmutable('2026-05-13T10:00:00Z');
        $driver = new MemoryDriver(['a' => [syncEvent('A'), new Event('B', 'Точка', $date, $date),
            new Event('C', 'Дроби', $date->modify('+1 microsecond'), $date->modify('+1 hour'))]]);
        $sync = new Synchronizer([
            'a' => (new CalendarClient($driver))->calendar('a'),
            'y' => (new Yandex('me@yandex.ru', 'password', $http))->calendar($target),
        ]);
        expectSyncSnapshot($http, $target, 'write');
        $plan = $sync->import('a', 'y');
        same([Problem::Unsupported, Problem::Unsupported], array_column($plan->issues, 'problem'));
        same(3, $sync->apply($plan)->skipped);
        $http->done();
    },
    'Не удалять событие, изменившееся между проверкой всей группы и адресным GET' => static function (): void {
        $http = new FakeHttp();
        $target = 'https://caldav.yandex.ru/calendars/me/work/';
        $id = $target . 'current.ics';
        $driver = new MemoryDriver(['a' => []]);
        $sync = new Synchronizer([
            'a' => (new CalendarClient($driver))->calendar('a'),
            'y' => (new Yandex('me@yandex.ru', 'password', $http))->calendar($target),
        ]);
        expectSyncSnapshot($http, $target, 'write', eventEntry($id, eventIcs('A')));
        expectSyncSnapshot($http, $target, 'write', eventEntry($id, eventIcs('A')));
        $http->expect('GET', $id, new Response(200, eventIcs('Новое имя'), ['etag' => '"v2"']));
        $plan = $sync->mirror('a', 'y');
        same(1, $plan->minimum());
        $result = $sync->apply($plan, allowDeletes: true);
        same(Problem::WriteFailed, $result->issues[0]->problem);
        same([], $result->succeeded);
        $http->done();
    },
    'Изменить описание в Яндексе с проверкой полей и ETag' => static function (): void {
        $http = new FakeHttp();
        $target = 'https://caldav.yandex.ru/calendars/me/work/';
        $id = $target . 'current.ics';
        $driver = new MemoryDriver(['a' => [syncEvent('A', 'Версия 2')]]);
        $sync = new Synchronizer([
            'a' => (new CalendarClient($driver))->calendar('a'),
            'y' => (new Yandex('me@yandex.ru', 'password', $http))->calendar($target),
        ]);
        expectSyncSnapshot($http, $target, 'write', eventEntry($id, eventIcs('A')));
        expectSyncSnapshot($http, $target, 'write', eventEntry($id, eventIcs('A')));
        $http->expect('GET', $id, new Response(200, eventIcs('A'), ['etag' => '"v1"']))
            ->expect('PUT', $id, static function (array $headers, string $body): Response {
                same('"v1"', $headers['If-Match']);
                same(true, str_contains($body, 'DESCRIPTION:Версия 2'));

                return new Response(204);
            });
        $plan = $sync->mirror('a', 'y');
        same(1, $plan->minimum());
        same(true, $sync->apply($plan)->successful());
        $http->done();
    },
];

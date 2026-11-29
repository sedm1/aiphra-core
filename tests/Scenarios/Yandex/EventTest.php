<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\EventStatus;
use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Providers\YandexCalendar\Provider;
use AiphraCore\Queries\DateRange;

return [
    'Создать и удалить событие в Яндекс Календаре' => static function (): void {
        $calendarId = 'https://caldav.yandex.ru/calendars/me/work/';
        $http = (new FakeHttp())->expect('PUT', $calendarId, static function (array $headers, string $body): Response {
            same('Basic ' . base64_encode('me@yandex.ru:app-password'), $headers['Authorization']);
            same('*', $headers['If-None-Match']);
            same(true, str_contains($body, 'SUMMARY:Планёрка'));
            same(true, str_contains($body, 'DTSTART:20260513T100000Z'));
            same(true, str_contains($body, 'DTEND:20260513T110000Z'));

            return new Response(201);
        }, matchPrefix: true);

        $events = (new Provider('me@yandex.ru', 'app-password', $http))->calendar($calendarId)->events();
        $event = $events->set([
            [EventField::Title, 'Планёрка'],
            [EventField::Start, new DateTimeImmutable('2026-05-13T10:00:00Z')],
            [EventField::End, new DateTimeImmutable('2026-05-13T11:00:00Z')],
        ])->add();
        same('Планёрка', $event->title);
        same(true, str_starts_with($event->id, $calendarId) && str_ends_with($event->id, '.ics'));

        $http->expect('GET', $event->id, new Response(200, eventIcs('Планёрка'), ['etag' => '"v1"']))
            ->expect('DELETE', $event->id, static function (array $headers): Response {
                same('"v1"', $headers['If-Match']);

                return new Response(204);
            });
        $result = $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$event->id]))->del();
        same([$event->id], array_keys($result->succeeded));
        same([], $result->failed);
        $http->done();
    },
    'Найти календарь, прочитать и изменить событие' => static function (): void {
        $calendarId = 'https://caldav.yandex.ru/calendars/me/work/';
        $eventId = $calendarId . 'event.ics';
        $properties = '<d:resourcetype><c:calendar/></d:resourcetype><d:displayname>Работа</d:displayname>';
        $home = multi(entry('/principals/users/me@yandex.ru/', '<c:calendar-home-set><d:href>/calendars/me/</d:href></c:calendar-home-set>'));
        $before = new Response(200, eventIcs('Раньше', extra: "STATUS:TENTATIVE\r\n"), ['etag' => '"v1"']);
        $http = (new FakeHttp())
            ->expect('PROPFIND', 'https://caldav.yandex.ru/principals/users/me@yandex.ru/', static function (array $headers) use ($home): Response {
                same('Basic ' . base64_encode('me@yandex.ru:app-password'), $headers['Authorization']);

                return $home;
            }, '0')
            ->expect('PROPFIND', 'https://caldav.yandex.ru/calendars/me/', multi(entry('/calendars/me/work/', $properties)), '1')
            ->expect('PROPFIND', $calendarId, multi(entry('/calendars/me/work/', $properties)), '0')
            ->expect('REPORT', $calendarId, static function (array $headers, string $body) use ($before): Response {
                same(true, str_contains($body, '<c:prop-filter name="STATUS"><c:text-match>TENTATIVE</c:text-match>'));

                return multi(eventEntry('/calendars/me/work/event.ics', $before->body));
            })
            ->expect('GET', $eventId, $before)
            ->expect('GET', $eventId, $before)
            ->expect('PUT', $eventId, static function (array $headers, string $body): Response {
                same('"v1"', $headers['If-Match']);
                same(true, str_contains($body, 'SUMMARY:Иначе'));

                return new Response(204);
            })
            ->expect('GET', $eventId, new Response(200, eventIcs('Иначе')));
        $provider = (new Provider('me@yandex.ru', 'app-password', $http))->setTimezone(new DateTimeZone('Europe/Moscow'));
        same($calendarId, $provider->calendars()->get()[0]->id);
        $reader = $provider->calendar($calendarId);
        same('Работа', $reader->get()->name);
        $query = $reader->events();
        $date = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13T09:00:00Z'), new DateTimeImmutable('2026-05-13T12:00:00Z'))]);
        $event = $query->setFilters([$date, new Filter(EventField::Status, Operator::Equals, [EventStatus::Tentative])])->get()[0];
        same('Раньше', $event->title);
        same('13:00 Europe/Moscow', $event->start->format('H:i e'));
        $selected = $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$eventId]));
        same('Раньше', $selected->get()[0]->title);
        same('Иначе', $selected->set([[EventField::Title, 'Иначе']])->edit()->succeeded[$eventId]->title);
        same('Иначе', $selected->edit()->succeeded[$eventId]->title);
        $http->done();
    },
];

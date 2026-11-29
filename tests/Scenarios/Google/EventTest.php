<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Providers\GoogleCalendar\Provider;

require_once dirname(__DIR__, 3) . '/packages/google/tests/Support/OAuth.php';

return [
    'Создать, изменить и удалить событие' => static function (): void {
        $http = new FakeHttp();
        $provider = (new Provider(googleCredentials(), 'person@example.test', $http))->setTimezone('Europe/Moscow');
        $http->done();
        expectGoogleToken($http)->expect('PUT', GOOGLE_DAV . 'work/events/', static function (array $headers, string $body): Response {
            same(false, isset($headers['If-None-Match']));
            same(true, str_contains($body, 'SUMMARY:Новое событие'));
            same(true, str_contains($body, 'DTSTART:20260513T090000Z'));

            return new Response(201, headers: ['location' => '/caldav/v2/work/events/google-id.ics']);
        }, matchPrefix: true);
        $events = $provider->calendar('work')->events();
        $event = $events->set([
            [EventField::Title, 'Новое событие'],
            [EventField::Start, new DateTimeImmutable('2026-05-13T09:00:00Z')],
            [EventField::End, new DateTimeImmutable('2026-05-13T10:00:00Z')],
        ])->add();
        same('Новое событие', $event->title);
        same('12:00 Europe/Moscow', $event->start->format('H:i e'));
        same(GOOGLE_DAV . 'work/events/google-id.ics', $event->id);
        $http->expect('GET', $event->id, new Response(200, eventIcs('Новое событие'), ['etag' => '"v1"']))
            ->expect('PUT', $event->id, static function (array $headers, string $body): Response {
                same('"v1"', $headers['If-Match']);
                same(true, str_contains($body, 'SUMMARY:Изменённое событие'));
                same(true, str_contains($body, 'DTSTART:20260513T100000Z'));

                return new Response(204);
            })
            ->expect('GET', $event->id, new Response(200, eventIcs('Изменённое событие'), ['etag' => '"v2"']))
            ->expect('DELETE', $event->id, static function (array $headers): Response {
                same('"v2"', $headers['If-Match']);

                return new Response(204);
            });
        $selected = $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$event->id]));
        $edited = $selected->set([[EventField::Title, 'Изменённое событие']])->edit()->succeeded[$event->id];
        same('Изменённое событие', $edited->title);
        same('13:00 Europe/Moscow', $edited->start->format('H:i e'));
        same([$event->id], array_keys($selected->del()->succeeded));
        $http->done();
    },
];

<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\{AuthorizationException, ValidationException};
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Providers\GoogleCalendar\Provider;

require_once __DIR__ . '/../Support/OAuth.php';

return [
    'Создание события требует обе даты до запроса' => static function (): void {
        $http = new FakeHttp();
        $events = (new Provider(googleCredentials(), 'person@example.test', $http))->calendar('work')->events();
        raises(ValidationException::class, fn () => $events->set([
            [EventField::Title, 'Без конца'],
            [EventField::Start, new DateTimeImmutable('2026-05-13T09:00:00Z')],
        ])->add());
        raises(ValidationException::class, fn () => $events->set([
            [EventField::Title, 'Без начала'],
            [EventField::End, new DateTimeImmutable('2026-05-13T10:00:00Z')],
        ])->add());
        $http->done();
    },
    'Календарь только для чтения отклоняет создание события' => static function (): void {
        $http = expectGoogleToken(new FakeHttp())->expect(
            'PUT', GOOGLE_DAV . 'work/events/', new Response(403), matchPrefix: true,
        );
        $provider = new Provider(googleCredentials(), 'person@example.test', $http);
        raises(AuthorizationException::class, fn () => $provider->calendar('work')->events()->set([
            [EventField::Title, 'New'],
            [EventField::Start, new DateTimeImmutable('2026-05-13T09:00:00Z')],
            [EventField::End, new DateTimeImmutable('2026-05-13T10:00:00Z')],
        ])->add());
        $http->done();
    },
    /**
     * Ответ сервера меняет порядок записей. Сопоставить успех, конфликт версии и 404 по ID.
     */
    'Результаты пакетного редактирования привязаны к ID' => static function (): void {
        $calendar = GOOGLE_DAV . 'work/events';
        $first = $calendar . '/first.ics';
        $second = $calendar . '/second.ics';
        $missing = $calendar . '/missing.ics';
        $http = expectGoogleToken(new FakeHttp())->expect('REPORT', $calendar, static function (array $headers, string $body): Response {
            same(false, isset($headers['Depth']));
            same(true, str_contains($body, '<c:calendar-multiget'));
            same(true, str_contains($body, '<d:getetag/>'));
            same(true, str_contains($body, '<d:href>/caldav/v2/work/events/first.ics</d:href>'));
            $first = entry('/caldav/v2/work/events/first.ics', '<d:getetag>"a"</d:getetag><c:calendar-data>' . xmlText(eventIcs('First')) . '</c:calendar-data>');
            $second = entry('/caldav/v2/work/events/second.ics', '<d:getetag>"b"</d:getetag><c:calendar-data>' . xmlText(eventIcs('Second')) . '</c:calendar-data>');

            return multi($second . '<d:response><d:href>/caldav/v2/work/events/missing.ics</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>' . $first);
        })->expect('PUT', $first, static function (array $headers, string $body): Response {
            same('"a"', $headers['If-Match']);
            same(true, str_contains($body, 'LOCATION:Room'));

            return new Response(204);
        })->expect('PUT', $second, static function (array $headers): Response {
            same('"b"', $headers['If-Match']);

            return new Response(412);
        });
        $events = (new Provider(googleCredentials(), 'person@example.test', $http))->calendar('work')->events();
        $ids = ['first' => $first, 'second' => $second, 'missing' => $missing, 'duplicate' => $first];
        $result = $events->setFilters(new Filter(EventField::Id, Operator::In, $ids))->set([[EventField::Location, 'Room']])->edit();
        same([$first], array_keys($result->succeeded));
        same('Room', $result->succeeded[$first]->location);
        same(412, $result->failed[$second]->getCode());
        same(404, $result->failed[$missing]->getCode());
        $http->done();
    },
];

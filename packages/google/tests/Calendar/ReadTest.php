<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\ProviderResponseException;
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Providers\GoogleCalendar\Provider;

require_once __DIR__ . '/../Support/OAuth.php';

return [
    'Календари и события читаются через CalDAV' => static function (): void {
        $http = expectGoogleToken(new FakeHttp())
            ->expect('PROPFIND', GOOGLE_DAV . 'person%40example.test/user', multi(entry(
                '/caldav/v2/person@example.test/user',
                '<c:calendar-home-set><d:href>/caldav/v2/</d:href></c:calendar-home-set>',
            )), '0')
            ->expect('PROPFIND', GOOGLE_DAV, multi(entry(
                '/caldav/v2/work@example.test/events/',
                '<d:resourcetype><c:calendar/></d:resourcetype><d:displayname>Работа</d:displayname>',
            )), '1')
            ->expect('REPORT', GOOGLE_DAV . 'work%40example.test/events', static function (array $headers): Response {
                same('Bearer token', $headers['Authorization']);

                return multi(eventEntry('/caldav/v2/work@example.test/events/e.ics', eventIcs('Демо')));
            });
        $provider = new Provider(googleCredentials(), 'person@example.test', $http);
        $calendars = $provider->calendars()->get();
        same('work@example.test', $calendars[0]->id);
        $calendar = $provider->calendar($calendars[0]->id);
        $events = $calendar->events();
        $query = $events->setFilters(new Filter(EventField::Title, Operator::Equals, ['Демо']));
        same(true, (new ReflectionObject($query))->hasMethod('edit'));
        same('Демо', $query->get()[0]->title);
        $http->done();
    },
    'Ошибка поиска календарей возвращается из CalDAV' => static function (): void {
        $http = expectGoogleToken(new FakeHttp())
            ->expect('PROPFIND', GOOGLE_DAV . 'person%40example.test/user', multi(entry(
                '/caldav/v2/person@example.test/user', '<d:displayname>Principal</d:displayname>',
            )), '0');
        $provider = new Provider(googleCredentials(), 'person@example.test', $http);
        raises(ProviderResponseException::class, fn () => $provider->calendars()->get());
        $http->done();
    },
];

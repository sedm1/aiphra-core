<?php

use AiphraCore\CalDav\Field\CalendarField;
use AiphraCore\Http\Response;
use AiphraCore\Providers\GoogleCalendar\Provider;

require_once dirname(__DIR__, 3) . '/packages/google/tests/Support/OAuth.php';

return [
    /**
     * Проверить, что ID с символом # из REST можно передать новому подключению CalDAV.
     */
    'Открыть через CalDAV календарь, созданный по REST' => static function (): void {
        $http = expectGoogleToken(new FakeHttp())
            ->expect('POST', GOOGLE_API . 'calendars', static function (array $headers, string $body): Response {
                same(['summary' => 'Работа', 'timeZone' => 'Europe/Moscow'], json_decode($body, true, flags: JSON_THROW_ON_ERROR));

                return new Response(200, '{"id":"a#b@group.calendar.google.com","summary":"Работа","timeZone":"Europe/Moscow"}');
            });
        $calendar = (new Provider(googleCredentials(), 'person@example.test', $http))->calendars()
            ->set([[CalendarField::Name, 'Работа'], [CalendarField::Timezone, 'Europe/Moscow']])->add();
        same('Работа', $calendar->name);
        same('Europe/Moscow', $calendar->timezone);
        $http->done();

        $url = GOOGLE_DAV . 'a%23b%40group.calendar.google.com/events';
        $fresh = expectGoogleToken(new FakeHttp())
            ->expect('PROPFIND', $url, multi(entry(
                '/caldav/v2/a%23b@group.calendar.google.com/events/',
                '<d:resourcetype><c:calendar/></d:resourcetype><d:displayname>Работа</d:displayname>',
            )), '0');
        same($calendar->id, (new Provider(googleCredentials(), 'person@example.test', $fresh))->calendar($calendar->id)->get()->id);
        $fresh->done();
    },
];

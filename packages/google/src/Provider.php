<?php

namespace AiphraCore\Providers\GoogleCalendar;

use AiphraCore\CalDav\{CalendarProvider, Client as CalDav};
use AiphraCore\Http\HttpClient;
use AiphraCore\Providers\GoogleCalendar\Internal\CalDavUrl;

/**
 * Подключение к Google Calendar через OAuth.
 *
 * @extends CalendarProvider<Events>
 */
final class Provider extends CalendarProvider {
    public const NAME = 'Google Calendar';

    private readonly Client $http;

    /**
     * Подключить CalDAV с адресом основного календаря для поиска.
     */
    public function __construct(OAuthCredentials $credentials, string $primaryCalendarId, ?HttpClient $http = null) {
        $this->http = new Client($credentials, $http);
        $dav = new CalDav(
            $this->http,
            CalDavUrl::principal($primaryCalendarId),
            calendarUrl: CalDavUrl::collection(...),
            calendarId: CalDavUrl::calendarId(...),
            conditionalCreate: false,
        );

        parent::__construct($dav, Events::class);
    }

    /**
     * Подготовить запрос чтения и создания календарей.
     */
    public function calendars(): Calendars {
        return new Calendars($this->reader, $this->http);
    }
}

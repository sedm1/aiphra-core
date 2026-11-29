<?php

use AiphraCore\CalDav\Field\CalendarField;
use AiphraCore\Exceptions\ProviderResponseException;
use AiphraCore\Http\Response;
use AiphraCore\Providers\GoogleCalendar\Provider;

require_once __DIR__ . '/../Support/OAuth.php';

return [
    'Некорректные данные календаря из REST отклоняются' => static function (): void {
        $http = expectGoogleToken(new FakeHttp())
            ->expect('POST', GOOGLE_API . 'calendars', new Response(200, '{"summary":"Work"}'))
            ->expect('POST', GOOGLE_API . 'calendars', new Response(200, '{"id":"work","summary":1}'));
        $provider = new Provider(googleCredentials(), 'person@example.test', $http);
        $query = $provider->calendars()->set([[CalendarField::Name, 'Work']]);
        raises(ProviderResponseException::class, fn () => $query->add());
        raises(ProviderResponseException::class, fn () => $query->add());
        $http->done();
    },
];

<?php

use AiphraCore\Exceptions\AuthenticationException;
use AiphraCore\Http\{Errors, Response};
use AiphraCore\Providers\GoogleCalendar\Client;

require_once __DIR__ . '/../Support/OAuth.php';

return [
    'После отказа токен обновляется при следующем запросе' => static function (): void {
        $http = expectGoogleToken(new FakeHttp(), 'old')->expect('GET', GOOGLE_API . 'calendars/one', new Response(401));
        expectGoogleToken($http, 'new')->expect('GET', GOOGLE_API . 'calendars/one', static function (array $headers): Response {
            same('Bearer new', $headers['Authorization']);

            return new Response(200);
        });
        $client = new Client(googleCredentials(), $http);
        raises(AuthenticationException::class, fn () => Errors::check($client->request('GET', GOOGLE_API . 'calendars/one')));
        same(200, $client->request('GET', GOOGLE_API . 'calendars/one')->status);
        $http->done();
    },
];

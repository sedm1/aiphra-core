<?php

use AiphraCore\Http\Response;
use AiphraCore\Providers\GoogleCalendar\OAuthCredentials;

const GOOGLE_DAV = 'https://apidata.googleusercontent.com/caldav/v2/';
const GOOGLE_API = 'https://www.googleapis.com/calendar/v3/';

/**
 * Собрать тестовые OAuth-данные.
 */
function googleCredentials(): OAuthCredentials {
    return new OAuthCredentials('client', 'secret', 'refresh');
}

/**
 * Добавить ожидаемый запрос обновления токена.
 */
function expectGoogleToken(FakeHttp $http, string $token = 'token'): FakeHttp {
    return $http->expect('POST', 'https://oauth2.googleapis.com/token', new Response(
        200,
        json_encode(['access_token' => $token, 'expires_in' => 3600], JSON_THROW_ON_ERROR),
    ));
}

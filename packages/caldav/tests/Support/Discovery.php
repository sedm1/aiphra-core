<?php

use AiphraCore\Http\Response;

/**
 * Вернуть домашнюю коллекцию с двумя календарями.
 */
function calendarHomeResponse(): Response {
    return multi(entry('/home/', '<d:resourcetype><d:collection/></d:resourcetype>')
        . entry('/home/work/', '<d:resourcetype><d:collection/><c:calendar/></d:resourcetype><d:displayname>Работа &amp; встречи</d:displayname>')
        . entry('/home/personal/', '<d:resourcetype><d:collection/><c:calendar/></d:resourcetype><d:displayname>Личное</d:displayname>'));
}

/**
 * Добавить ожидаемый переход к пользователю и его календарям.
 */
function expectCalendarDiscovery(FakeHttp $http): void {
    $http->expect('PROPFIND', 'https://dav.test/', multi(entry('/', '<d:current-user-principal><d:href>/users/me/</d:href></d:current-user-principal>',
        '<d:propstat><d:prop><c:calendar-home-set/></d:prop><d:status>HTTP/1.1 404 Not Found</d:status></d:propstat>')), '0')
        ->expect('PROPFIND', 'https://dav.test/users/me/', multi(entry('/users/me/', '<c:calendar-home-set><d:href>/home/</d:href></c:calendar-home-set>')), '0')
        ->expect('PROPFIND', 'https://dav.test/home/', calendarHomeResponse(), '1');
}

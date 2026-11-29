<?php

use AiphraCore\Exceptions\{ProviderResponseException, ResourceNotFoundException};
use AiphraCore\Http\Response;
use AiphraCore\Providers\CalDav\Provider;

require_once __DIR__ . '/../Support/Discovery.php';

return [
    'Чтение по ID проверяет адрес сервера' => static function (): void {
        $http = (new FakeHttp())->expect('PROPFIND', 'https://dav.test/home/work/', calendarHomeResponse(), '0');
        $provider = new Provider('https://dav.test/', $http);
        same('Работа & встречи', $provider->calendar('https://dav.test/home/work/')->get()->name);
        raises(ProviderResponseException::class, fn () => $provider->calendar('https://other.test/')->get());
        $http->done();
    },
    'Равнозначные ссылки дают один ID календаря' => static function (): void {
        $calendar = '<d:resourcetype><c:calendar/></d:resourcetype><d:displayname>Work</d:displayname>';
        $http = (new FakeHttp())
            ->expect('PROPFIND', 'https://dav.test/', multi(entry('/', '<c:calendar-home-set><d:href>/home/</d:href></c:calendar-home-set>')), '0')
            ->expect('PROPFIND', 'https://dav.test/home/', multi(entry('/home/wo%72k/', $calendar)), '1')
            ->expect('PROPFIND', 'https://dav.test/home/work/', multi(entry('/home/work/', $calendar)), '0');
        $provider = new Provider('https://dav.test/', $http);
        $id = $provider->calendars()->get()[0]->id;
        same($id, $provider->calendar($id)->get()->id);
        $http->done();
    },
    'Ошибки чтения календаря различаются по типу' => static function (): void {
        $http = (new FakeHttp())
            ->expect('PROPFIND', 'https://dav.test/broken/', new Response(207, '<wrong/>'), '0')
            ->expect('PROPFIND', 'https://dav.test/missing/', new Response(404), '0');
        $provider = new Provider('https://dav.test/', $http);
        raises(ProviderResponseException::class, fn () => $provider->calendar('/broken/')->get());
        raises(ResourceNotFoundException::class, fn () => $provider->calendar('/missing/')->get());
        $http->done();
    },
];

<?php

use AiphraCore\Providers\CalDav\Provider;

return [
    'Пустой список прав запрещает запись, закрытый список оставляет права неизвестными' => static function (): void {
        $url = 'https://dav.test/work/';
        $metadata = '<d:resourcetype><c:calendar/></d:resourcetype>';
        $denied = '<d:propstat><d:prop><d:current-user-privilege-set/></d:prop><d:status>HTTP/1.1 403 Forbidden</d:status></d:propstat>';
        $http = (new FakeHttp())
            ->expect('PROPFIND', $url, multi(entry($url, $metadata . '<d:current-user-privilege-set/>')))
            ->expect('PROPFIND', $url, multi(entry($url, $metadata, $denied)));
        $calendar = (new Provider('https://dav.test/', $http))->calendar($url);
        $permissions = $calendar->get()->eventPermissions;
        same(false, $permissions?->create);
        same(false, $permissions?->update);
        same(false, $permissions?->delete);
        same(null, $calendar->get()->eventPermissions);
        $http->done();
    },
];

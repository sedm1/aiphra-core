<?php

namespace AiphraCore\Providers\CalDav;

use AiphraCore\CalDav\{CalendarProvider, Client};
use AiphraCore\Http\{CurlClient, HttpClient};

/**
 * Подключение к серверу CalDAV со сменным HTTP-клиентом.
 */
final class Provider extends CalendarProvider {
    public const NAME = 'CalDAV';

    /**
     * Создать драйвер с начальным адресом для поиска календарей.
     */
    public function __construct(string $url, ?HttpClient $http = null) {
        $dav = new Client($http ?? new CurlClient(), $url);

        parent::__construct($dav);
    }
}

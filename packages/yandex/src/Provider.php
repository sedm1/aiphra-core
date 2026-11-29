<?php

namespace AiphraCore\Providers\YandexCalendar;

use AiphraCore\CalDav\{BasicAuth, CalendarProvider, Client as CalDav};
use AiphraCore\CalDav\Event\EditableEventQuery;
use AiphraCore\Http\{CurlClient, HttpClient};
use SensitiveParameter;

/**
 * Подключение к Яндекс Календарю через CalDAV.
 *
 * @extends CalendarProvider<EditableEventQuery>
 */
final class Provider extends CalendarProvider {
    public const NAME = 'Yandex Calendar';
    private const PRINCIPALS = 'https://caldav.yandex.ru/principals/users/';

    /**
     * Подключить CalDAV с логином и паролем приложения.
     */
    public function __construct(string $login, #[SensitiveParameter] string $appPassword, ?HttpClient $http = null) {
        $auth = new BasicAuth($http ?? new CurlClient(), $login, $appPassword);
        // Сохранить @ в URL пользователя Яндекса.
        $principal = self::PRINCIPALS . str_replace('%40', '@', rawurlencode($login)) . '/';

        parent::__construct(new CalDav($auth, $principal), EditableEventQuery::class);
    }
}

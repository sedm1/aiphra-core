<?php

namespace AiphraCore\Providers\GoogleCalendar\Internal;

use AiphraCore\Exceptions\{ProviderResponseException, ValidationException};

/**
 * Адреса Google CalDAV и сопоставление с ID календаря.
 *
 * @internal
 */
final class CalDavUrl {
    private const BASE = 'https://apidata.googleusercontent.com/caldav/v2/';

    /**
     * Собрать адрес пользователя для поиска календарей.
     */
    public static function principal(string $id): string {
        return self::base($id) . '/user';
    }

    /**
     * Собрать адрес коллекции событий календаря.
     */
    public static function collection(string $id): string {
        return self::base($id) . '/events';
    }

    /**
     * Извлечь публичный ID календаря из адреса CalDAV.
     */
    public static function calendarId(string $url): string {
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        if (!preg_match('~^/caldav/v2/([^/]+)(?:/events)?/?$~D', $path, $matches)) {
            throw new ProviderResponseException('Unexpected Google CalDAV calendar path.');
        }

        return rawurldecode($matches[1]);
    }

    /**
     * Закодировать ID как сегмент URL.
     */
    private static function base(string $id): string {
        if ($id === '' || $id === '.' || $id === '..') {
            throw new ValidationException('Google calendar ID is required.');
        }

        return self::BASE . rawurlencode($id);
    }
}

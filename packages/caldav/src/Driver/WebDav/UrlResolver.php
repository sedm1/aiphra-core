<?php

namespace AiphraCore\CalDav\WebDav;

use AiphraCore\Exceptions\{InvalidConfigurationException, ProviderResponseException, ValidationException};

/**
 * Преобразование и проверка URL WebDAV.
 *
 * @internal
 */
final readonly class UrlResolver {
    private string $origin;

    /**
     * Проверить URL и сохранить origin сервера.
     */
    public function __construct(private string $endpoint) {
        if (!self::isHttpUrl($endpoint)) {
            throw new InvalidConfigurationException('A CalDAV endpoint must be an absolute HTTP(S) URL without credentials or fragments.');
        }
        $this->origin = self::origin($endpoint);
    }

    /**
     * Разрешить ссылку, сверить origin и нормализовать путь.
     */
    public function resolve(string $url, ?string $relativeTo = null): string {
        $absoluteUrl = self::makeAbsolute($url, $relativeTo ?? $this->endpoint);
        $this->requireSameServer($absoluteUrl);

        return $this->normalizePath($absoluteUrl);
    }

    /**
     * Разрешить адрес прямого потомка коллекции.
     */
    public function resolveChild(string $collectionUrl, string $href): string {
        $base = UrlResolver::collectionBase($collectionUrl);
        $url = $this->resolve($href, $base);
        $collection = self::pathSegments($base);
        $child = self::pathSegments($url);
        if (count($child) !== count($collection) + 1 || array_slice($child, 0, count($collection)) !== $collection
            || str_ends_with(parse_url($url, PHP_URL_PATH) ?: '/', '/')) {
            throw new ValidationException('The resource does not belong to the selected collection.');
        }

        return $url;
    }

    /**
     * Сопоставить эквивалентные URL с учётом строки запроса.
     */
    public static function resourceKey(string $url): string {
        return serialize([self::pathSegments($url), parse_url($url, PHP_URL_QUERY)]);
    }

    /**
     * Добавить слеш к пути коллекции, сохраняя строку запроса.
     */
    public static function collectionBase(string $url): string {
        [$path, $query] = array_pad(explode('?', $url, 2), 2, null);
        $path = str_ends_with($path, '/') ? $path : $path . '/';

        return $query === null ? $path : $path . '?' . $query;
    }

    /**
     * Получить полный URL по ссылке и базовому адресу.
     */
    private static function makeAbsolute(string $url, string $baseUrl): string {
        if ($url === '') {
            return $baseUrl;
        }
        if (str_starts_with($url, '//')) {
            return parse_url($baseUrl, PHP_URL_SCHEME) . ':' . $url;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            return $url;
        }
        $basePath = parse_url($baseUrl, PHP_URL_PATH) ?: '/';
        if (str_starts_with($url, '?')) {
            return self::origin($baseUrl) . $basePath . $url;
        }
        $baseDirectory = substr($basePath, 0, strrpos($basePath, '/') + 1);
        $path = str_starts_with($url, '/') ? $url : $baseDirectory . $url;

        return self::origin($baseUrl) . $path;
    }

    /**
     * Сверить схему, хост и порт с сервером.
     */
    private function requireSameServer(string $url): void {
        if (!self::isHttpUrl($url) || self::origin($url) !== $this->origin) {
            throw new ProviderResponseException('CalDAV href must remain on the configured HTTP(S) origin.');
        }
    }

    /**
     * Нормализовать путь, сохраняя кодирование зарезервированных символов.
     */
    private function normalizePath(string $url): string {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $path = preg_replace_callback('/%[0-9a-f]{2}/i', static function (array $match): string {
            $char = rawurldecode($match[0]);

            // %2F остаётся частью сегмента пути.
            return rawurlencode($char) === $char ? $char : strtoupper($match[0]);
        }, $path);
        if (str_ends_with($path, '/.') || str_ends_with($path, '/..')) {
            $path .= '/';
        }
        $segments = [];
        foreach (explode('/', substr($path, 1)) as $segment) {
            switch ($segment) {
                case '..':
                    array_pop($segments);
                    break;
                case '.':
                    break;
                default:
                    $segments[] = $segment;
            }
        }
        $normalizedUrl = $this->origin . '/' . implode('/', $segments);
        $query = parse_url($url, PHP_URL_QUERY);

        return $normalizedUrl . ($query === null ? '' : '?' . $query);
    }

    /**
     * Проверить абсолютный HTTP(S) URL без учётных данных и фрагмента.
     */
    private static function isHttpUrl(string $url): bool {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)
            && parse_url($url, PHP_URL_USER) === null
            && parse_url($url, PHP_URL_FRAGMENT) === null;
    }

    /**
     * Декодировать сегменты и проверить разделители и переходы между папками.
     *
     * @return list<string>
     */
    private static function pathSegments(string $url): array {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $parts = explode('/', substr($path, 1));
        if (str_ends_with($path, '/')) {
            array_pop($parts);
        }
        $segments = array_map(rawurldecode(...), $parts);
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..' || strpbrk($segment, "/\\\\\x00") !== false) {
                throw new ValidationException('Invalid WebDAV resource path.');
            }
        }

        return $segments;
    }

    /**
     * Собрать origin с нормализованными схемой, хостом и портом.
     */
    private static function origin(string $url): string {
        $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?: '');
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?: '');
        $port = parse_url($url, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80);
        $defaultPort = $scheme === 'https' ? 443 : 80;

        return $scheme . '://' . $host . ($port === $defaultPort ? '' : ':' . $port);
    }
}

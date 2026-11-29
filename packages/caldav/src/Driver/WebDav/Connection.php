<?php

namespace AiphraCore\CalDav\WebDav;

use AiphraCore\Http\{HttpClient, Response};

/**
 * Соединение с сервером WebDAV.
 * @internal
 */
final readonly class Connection {
    public UrlResolver $urls;

    /**
     * Подключить транспорт к адресу сервера.
     */
    public function __construct(private HttpClient $http, public string $serverUrl) {
        $this->urls = new UrlResolver($serverUrl);
    }

    /**
     * Прочитать свойства ресурса и при необходимости прямых потомков.
     *
     * @return iterable<Resource>
     */
    public function propfind(string $url, string $properties, bool $includeChildren = false): iterable {
        $body = '<?xml version="1.0" encoding="utf-8"?>'
            . '<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">'
            . '<d:prop>' . $properties . '</d:prop></d:propfind>';

        return ResponseParser::parse($this->request('PROPFIND', $url, [
            'Depth' => $includeChildren ? '1' : '0',
            'Content-Type' => 'application/xml; charset=utf-8',
        ], $body));
    }

    /**
     * Передать HTTP-запрос выбранному транспорту.
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response {
        return $this->http->request($method, $url, $headers, $body);
    }
}

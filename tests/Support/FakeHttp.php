<?php

use AiphraCore\Http\{HttpClient, Response};

/**
 * HTTP-транспорт с очередью ожидаемых запросов.
 */
final class FakeHttp implements HttpClient {
    /**
     * @var list<array{string, string, Response|Closure, ?string, bool}>
     */
    private array $steps = [];

    /**
     * Добавить ожидаемый запрос и ответ.
     */
    public function expect(string $method, string $url, Response|Closure $response, ?string $depth = null, bool $matchPrefix = false): self {
        $this->steps[] = [$method, $url, $response, $depth, $matchPrefix];

        return $this;
    }

    /**
     * Сверить запрос с очередью и вернуть заданный ответ.
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response {
        $step = array_shift($this->steps);
        if ($step === null) {
            throw new RuntimeException('Unexpected HTTP: ' . $method . ' ' . $url);
        }
        [$expectedMethod, $expectedUrl, $response, $depth, $matchPrefix] = $step;
        same($expectedMethod, $method);
        if ($matchPrefix) {
            same(true, str_starts_with($url, $expectedUrl));
        } else {
            same($expectedUrl, $url);
        }
        if ($depth !== null) {
            same($depth, $headers['Depth'] ?? null);
        }
        if ($method === 'PROPFIND') {
            $xml = new DOMDocument();
            same(true, $xml->loadXML($body ?? ''));
            same('propfind', $xml->documentElement?->localName);
            same('DAV:', $xml->documentElement?->namespaceURI);
        }

        return $response instanceof Closure ? $response($headers, $body) : $response;
    }

    /**
     * Проверить, что выполнены все ожидаемые запросы.
     */
    public function done(): void {
        same([], $this->steps);
    }
}

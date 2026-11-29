<?php

namespace AiphraCore\Http;

/**
 * Контракт заменяемого HTTP-транспорта.
 */
interface HttpClient {
    /**
     * Отправить HTTP-запрос и вернуть ответ.
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response;
}

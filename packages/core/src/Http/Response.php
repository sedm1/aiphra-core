<?php

namespace AiphraCore\Http;

use AiphraCore\Exceptions\ProviderResponseException;
use JsonException;

/**
 * Статус, тело и заголовки HTTP-ответа.
 */
final readonly class Response {
    /**
     * Принять ответ от транспорта.
     *
     * @param array<string, string> $headers Имена заголовков в нижнем регистре.
     */
    public function __construct(public int $status, public string $body = '', public array $headers = []) {}

    /**
     * Декодировать JSON-объект. Целые имена полей становятся ключами int.
     *
     * @return array<array-key, mixed>
     */
    public function json(): array {
        try {
            $data = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ProviderResponseException('Provider returned invalid JSON.', previous: $exception);
        }
        if (!is_array($data) || !str_starts_with(ltrim($this->body), '{')) {
            throw new ProviderResponseException('Provider response must be a JSON object.');
        }

        return $data;
    }
}

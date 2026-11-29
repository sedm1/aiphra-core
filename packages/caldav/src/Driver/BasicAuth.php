<?php

namespace AiphraCore\CalDav;

use AiphraCore\Exceptions\InvalidConfigurationException;
use AiphraCore\Http\{HttpClient, Response};
use SensitiveParameter;

/**
 * Basic-аутентификация по логину и паролю приложения.
 */
final readonly class BasicAuth implements HttpClient {
    private string $authorization;

    /**
     * Проверить учётные данные и собрать заголовок Basic.
     */
    public function __construct(private HttpClient $http, string $username, #[SensitiveParameter] string $password) {
        if ($username === '' || $password === '' || str_contains($username, ':')) {
            throw new InvalidConfigurationException('A CalDAV username and app password are required.');
        }
        $this->authorization = 'Basic ' . base64_encode($username . ':' . $password);
    }

    /**
     * Отправить запрос с учётными данными только по HTTPS.
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response {
        if (!str_starts_with($url, 'https://')) {
            throw new InvalidConfigurationException('CalDAV Basic authentication requires HTTPS.');
        }

        return $this->http->request($method, $url, ['Authorization' => $this->authorization] + $headers, $body);
    }
}

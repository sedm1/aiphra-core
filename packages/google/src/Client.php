<?php

namespace AiphraCore\Providers\GoogleCalendar;

use AiphraCore\Exceptions\AuthenticationException;
use AiphraCore\Http\{CurlClient, Errors, HttpClient, Response};

/**
 * HTTP-транспорт Google с обновлением OAuth-токена.
 */
final class Client implements HttpClient {
    private readonly HttpClient $http;
    private ?string $accessToken = null;
    private int $expiresAt = 0;

    /**
     * Подключить учётные данные и HTTP-транспорт.
     */
    public function __construct(private readonly OAuthCredentials $credentials, ?HttpClient $http = null) {
        $this->http = $http ?? new CurlClient();
    }

    /**
     * Отправить запрос с токеном. После 401 обновить его при следующем запросе.
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response {
        $response = $this->http->request($method, $url, ['Authorization' => 'Bearer ' . $this->accessToken()] + $headers, $body);
        if ($response->status === 401) {
            $this->accessToken = null;
        }

        return $response;
    }

    /**
     * Вернуть действующий токен или обновить его перед истечением.
     */
    private function accessToken(): string {
        if ($this->accessToken !== null && time() < $this->expiresAt) {
            return $this->accessToken;
        }
        $response = $this->http->request('POST', 'https://oauth2.googleapis.com/token', [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'grant_type' => 'refresh_token',
            'client_id' => $this->credentials->clientId(),
            'client_secret' => $this->credentials->clientSecret(),
            'refresh_token' => $this->credentials->refreshToken(),
        ], '', '&', PHP_QUERY_RFC3986));
        if ($response->status === 400 || $response->status === 401) {
            throw new AuthenticationException('Google rejected OAuth credentials.', $response->status);
        }
        Errors::check($response);
        $token = $response->json();
        $now = time();
        $expiresIn = $token['expires_in'] ?? null;
        $lifetime = is_int($expiresIn) || is_string($expiresIn)
            ? filter_var($expiresIn, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX - $now]])
            : false;
        $accessToken = $token['access_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '') {
            throw new AuthenticationException('Google returned an invalid access token.');
        }
        if ($lifetime === false) {
            throw new AuthenticationException('Google returned an invalid access token lifetime.');
        }
        $this->accessToken = $accessToken;
        // Оставить запас на время запроса.
        $this->expiresAt = $now + max(1, $lifetime - 30);

        return $accessToken;
    }
}

<?php

namespace AiphraCore\Providers\GoogleCalendar;

use AiphraCore\Exceptions\InvalidConfigurationException;
use SensitiveParameter;

/**
 * Учётные данные для получения токена Google.
 */
final readonly class OAuthCredentials {
    /**
     * Принять непустые учётные данные OAuth.
     */
    public function __construct(
        private string $clientId,
        #[SensitiveParameter] private string $clientSecret,
        #[SensitiveParameter] private string $refreshToken,
    ) {
        if ($clientId === '' || $clientSecret === '' || $refreshToken === '') {
            throw new InvalidConfigurationException('Google OAuth credentials must not be empty.');
        }
    }

    /**
     * Вернуть ID приложения.
     */
    public function clientId(): string {
        return $this->clientId;
    }

    /**
     * Вернуть секрет приложения.
     */
    public function clientSecret(): string {
        return $this->clientSecret;
    }

    /**
     * Вернуть токен обновления.
     */
    public function refreshToken(): string {
        return $this->refreshToken;
    }
}

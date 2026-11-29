<?php

use AiphraCore\Exceptions\InvalidConfigurationException;
use AiphraCore\Http\CurlClient;

return [
    'HTTP-транспорт требует расширение cURL' => static function (): void {
        if (extension_loaded('curl')) {
            new CurlClient();

            return;
        }
        raises(InvalidConfigurationException::class, fn () => new CurlClient());
    },
];

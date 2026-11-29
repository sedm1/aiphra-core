<?php

use AiphraCore\Exceptions\ProviderResponseException;
use AiphraCore\Http\Response;

return [
    'Ответ JSON должен содержать объект' => static function (): void {
        same([1 => 'one'], (new Response(200, '{"1":"one"}'))->json());
        raises(ProviderResponseException::class, fn () => (new Response(200, '[]'))->json());
    },
];

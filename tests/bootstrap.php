<?php

require_once __DIR__ . '/Support/Assertions.php';
require_once __DIR__ . '/Support/FakeHttp.php';
require_once __DIR__ . '/Support/CalDavFixtures.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

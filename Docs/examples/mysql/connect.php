<?php

$dsn = getenv('MYSQL_DSN');
if (!$dsn || !str_starts_with($dsn, 'mysql:') || !str_contains($dsn, 'dbname=')) {
    throw new RuntimeException('Укажите отдельную тестовую базу MySQL в MYSQL_DSN.');
}

return new PDO($dsn, getenv('MYSQL_USER') ?: null, (string) getenv('MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

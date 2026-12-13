<?php

$pdo = require __DIR__ . '/connect.php';
if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) {
    throw new RuntimeException('Выберите пустую базу. Существующие таблицы оставлены без изменений.');
}
$schema = file_get_contents(__DIR__ . '/schema.sql');
if ($schema === false) {
    throw new RuntimeException('Не удалось прочитать schema.sql.');
}
foreach (explode(';', $schema) as $statement) {
    if (trim($statement) !== '') {
        $pdo->exec($statement);
    }
}
echo "Таблицы calendars и events созданы.\n";

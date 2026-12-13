# Календарь на MySQL

[Документация](../README.md) · [Контракты драйвера](README.md) · [Импорт событий](../sync/README.md)

Пример показывает полный путь от двух таблиц MySQL до запроса `events()->get()`. Приложение хранит календари, определяет владельца и выполняет SQL. Aiphra формирует выборку, проверяет фильтры и передаёт драйверу данные события.

## Файлы примера

| Файл | Назначение |
| --- | --- |
| [schema.sql](../examples/mysql/schema.sql) | Таблицы `calendars` и `events` с внешним ключом и индексами |
| [connect.php](../examples/mysql/connect.php) | Подключение PDO по параметрам из окружения |
| [setup.php](../examples/mysql/setup.php) | Однократная подготовка пустой базы |
| [MySqlDriver.php](../examples/mysql/MySqlDriver.php) | Реализация `Reader`, `EventWriter` и `EventWriteValidator` |

## Подготовка

Выполните `composer install` в корне репозитория. Понадобятся MySQL, PHP с `pdo_mysql` и отдельная пустая база. Пример использует базу `aiphra_demo` на локальном сервере. Её можно заранее создать под пользователем, у которого есть право создавать базы.

```sql
CREATE DATABASE aiphra_demo CHARACTER SET utf8mb4;
```

В Bash задайте параметры подключения и выполните подготовку таблиц. У пользователя MySQL должны быть права на создание таблиц и работу с ними в этой базе.

```bash
export MYSQL_DSN='mysql:host=127.0.0.1;port=3306;dbname=aiphra_demo;charset=utf8mb4'
read -rp 'Пользователь MySQL ' MYSQL_USER
read -rsp 'Пароль MySQL ' MYSQL_PASSWORD && echo
export MYSQL_USER MYSQL_PASSWORD
php Docs/examples/mysql/setup.php
```

Команда создаёт две таблицы и завершает работу. Если база уже содержит таблицы, выполнение остановится до изменения схемы. Для повторных запусков примера достаточно сохранить параметры подключения в окружении.

## Создание календаря и чтение событий за день

Сохраните весь блок в `example.php` в корне репозитория и выполните `php example.php`. Пример создаст календарь «Работа», добавит одну встречу и выведет `10:00  Планёрка`. В конце транзакция откатится. Таблицы останутся, счётчики `AUTO_INCREMENT` могут увеличиться.

```php
<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Queries\DateRange;
use AiphraCore\Sources\CalendarClient;
use Example\Calendar\MySqlDriver;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/Docs/examples/mysql/MySqlDriver.php';

$pdo = require __DIR__ . '/Docs/examples/mysql/connect.php';
$ownerId = 42;
$driver = new MySqlDriver($pdo, $ownerId);
$local = CalendarClient::editable($driver);

$pdo->beginTransaction();
try {
    $insert = $pdo->prepare('INSERT INTO calendars (owner_id, name, timezone) VALUES (?, ?, ?)');
    $insert->execute([$ownerId, 'Работа', 'Europe/Moscow']);
    $calendarId = $pdo->lastInsertId();
    $calendar = $local->calendar($calendarId);

    $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
    $calendar->events()->set([
        'title' => 'Планёрка',
        'start' => $today->setTime(10, 0),
        'end' => $today->setTime(10, 30),
    ])->add();

    $day = new DateRange($today, $today->modify('+1 day'));
    $filter = new Filter('date', Operator::Between, [$day]);
    $events = $calendar->events()->setFilters($filter)->get();

    foreach ($events as $event) {
        echo $event->start->format('H:i') . "  $event->title" . PHP_EOL;
    }
} finally {
    $pdo->rollBack();
}
```

## Откуда берутся значения

* `$pdo` возвращает [файл подключения](../examples/mysql/connect.php). В приложении можно использовать существующее подключение PDO.
* `$ownerId` равен `42` только для демонстрации. В рабочем приложении это ID авторизованного пользователя из доверенного контекста приложения.
* `$driver` создаётся вызовом `new MySqlDriver($pdo, $ownerId)`. В классе находятся SQL-запросы к данным конкретного владельца.
* `$calendarId` возвращает MySQL сразу после вставки календаря. Для существующего календаря ID можно получить из списка `calendars()->get()`.
* `$filter` ограничивает выборку интервалом от сегодняшней до завтрашней полуночи по Москве.

## Почему драйвер устроен так

**Доступ к данным.** При чтении и записи запросы проверяют `owner_id`. Даже если приложение передаст ID чужого календаря, запрос не должен вернуть или изменить его данные. В этой схеме владелец имеет все три права на события.

**Период.** Для предварительного отбора драйвер использует ID и границы периода из `Selection`. Условие SQL сохраняет события нулевой длительности на левой границе. Точную проверку пересечения выполняет ядро.

**Часовые пояса.** Время хранится в UTC с точностью до микросекунд. При чтении оно переводится в пояс календаря. У событий на весь день сохраняются календарные даты. Например, выходной 12 мая должен оставаться выходным 12 мая и при переносе из другого часового пояса.

**Одновременные изменения.** Драйвер сохраняет `revision` в `Event::native()`. При обновлении и удалении SQL проверяет владельца, календарь, ID и версию строки. Если запись уже изменилась, драйвер сообщает об ошибке. Проверка выполняется внутри запроса записи.

**Проверка полей.** `validateEvent()` заранее проверяет длину названия, места и описания. Если хотя бы одна запланированная запись не помещается в столбец, [синхронизация](../sync/execution.md) остановится до первой записи. Драйвер повторяет проверку при сохранении.

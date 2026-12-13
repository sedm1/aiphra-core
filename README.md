# Aiphra Core

PHP-библиотека для работы с календарями разных сервисов и собственной базы данных через единый API.

* Получение расписания за день, неделю или любой другой период.
* Поиск событий по названию, времени, участникам и ID.
* Создание, изменение и удаление событий.
* Импорт и синхронизация двух и более календарей.

В Google Calendar библиотека читает и записывает события через CalDAV. Для создания самого календаря используется REST API Google. Календарь из собственной базы подключается через [драйвер приложения](Docs/drivers/README.md).

## Установка

Для работы с Google Calendar нужны PHP 8.5 или новее, Composer и расширения `curl` и `dom`. В каталоге приложения с `composer.json` добавьте репозиторий Aiphra и установите провайдер Google.

```bash
composer config repositories.aiphra composer https://sedm1.github.io/aiphra-core/
composer require aiphra/google
```

Composer установит `aiphra/core` и `aiphra/caldav` вместе с провайдером. Для работы с исходниками библиотеки достаточно выполнить `composer install` в корне репозитория.

## Список календарей Google

Один раз [настройте доступ к Google](Docs/providers/google.md). Сохраните блок целиком в `example.php` рядом с `composer.json` и запустите `php example.php`. Примеры независимы друг от друга.

```php
<?php

use AiphraCore\Providers\GoogleCalendar\OAuthCredentials;
use AiphraCore\Providers\GoogleCalendar\Provider as GoogleCalendar;

require __DIR__ . '/vendor/autoload.php';

$auth = new OAuthCredentials(
    getenv('GOOGLE_CLIENT_ID'),
    getenv('GOOGLE_CLIENT_SECRET'),
    getenv('GOOGLE_REFRESH_TOKEN'),
);
$calendarId = getenv('GOOGLE_CALENDAR_ID');
$google = new GoogleCalendar($auth, $calendarId);

foreach ($google->calendars()->get() as $calendar) {
    echo "$calendar->name ($calendar->id)" . PHP_EOL;
}
```

## Создание события

Пример добавит в основной календарь встречу на завтра с 11:00 до 11:30 по Москве. Каждый запуск создаёт новую запись.

```php
<?php

use AiphraCore\Providers\GoogleCalendar\OAuthCredentials;
use AiphraCore\Providers\GoogleCalendar\Provider as GoogleCalendar;

require __DIR__ . '/vendor/autoload.php';

$auth = new OAuthCredentials(
    getenv('GOOGLE_CLIENT_ID'),
    getenv('GOOGLE_CLIENT_SECRET'),
    getenv('GOOGLE_REFRESH_TOKEN'),
);
$calendarId = getenv('GOOGLE_CALENDAR_ID');
$google = new GoogleCalendar($auth, $calendarId);
$start = new DateTimeImmutable('tomorrow 11:00', new DateTimeZone('Europe/Moscow'));

$meeting = $google->calendar($calendarId)->events()->set([
    'title' => 'Обсуждение макетов',
    'start' => $start,
    'end'   => $start->modify('+30 minutes'),
])->add();

echo $meeting->id . PHP_EOL;
```

## Синхронизация

Если в Google Calendar пять встреч, а в Яндекс Календаре уже есть три из них, `import()` запланирует два добавления. Изменения запишутся только после вызова `apply()`.

Для проверки без учётных записей в репозитории есть [пример с пятью календарями](Docs/examples/merge.php). Первое объединение добавит десять недостающих событий. При повторном расчёте план будет пустым. Запустите пример из корня репозитория после `composer install`.

```bash
php Docs/examples/merge.php
```

## Документация

* [Установка и выбор модулей](Docs/README.md)
* [Подключение Google Calendar](Docs/providers/google.md) и [работа с CalDAV-сервером](Docs/providers/caldav.md)
* [Расписание и фильтры](Docs/events/reading.md) и [запись событий](Docs/events/writing.md)
* [Собственный календарь на MySQL](Docs/drivers/mysql.md)
* [Импорт из Google в Яндекс и другие режимы синхронизации](Docs/sync/README.md)

## Лицензия

Aiphra Core распространяется по [лицензии MIT](LICENSE).

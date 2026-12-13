# Подключение к CalDAV-серверу

[Документация](../README.md) · [Запись событий](../events/writing.md) · [Права при синхронизации](../sync/execution.md)

CalDAV поддерживает чтение и запись. В пакете `aiphra/caldav` есть готовый провайдер для чтения и драйвер, через который доступны оба режима. Модули Google и Яндекса используют этот драйвер для работы с событиями.

| Способ подключения | Операции с событиями |
| --- | --- |
| `AiphraCore\Providers\CalDav\Provider` | Чтение |
| `AiphraCore\CalDav\Client` и `AiphraCore\CalDav\Event\EditableEventQuery` | Чтение, создание, изменение и удаление в пределах прав пользователя |

## Параметры подключения

Примеры рассчитаны на сервер, который поддерживает Basic-аутентификацию по HTTPS. Для Google используйте [провайдер с OAuth](google.md). Укажите адрес, с которого сервер разрешает поиск календарей пользователя, логин и пароль приложения.

```bash
read -rp 'Адрес CalDAV по HTTPS ' DAV_URL
read -rp 'Логин ' DAV_LOGIN
read -rsp 'Пароль приложения ' DAV_PASSWORD && echo
export DAV_URL DAV_LOGIN DAV_PASSWORD
```

## Только чтение

Сохраните блок целиком в `example.php` рядом с `composer.json` и запустите `php example.php`. Этот провайдер даёт доступ к `get()`. Даже если учётная запись допускает запись, у полученного запроса нет методов `add()`, `edit()` и `del()`.

```php
<?php

use AiphraCore\CalDav\BasicAuth;
use AiphraCore\Http\CurlClient;
use AiphraCore\Providers\CalDav\Provider;

require __DIR__ . '/vendor/autoload.php';

$http = new BasicAuth(new CurlClient(), getenv('DAV_LOGIN'), getenv('DAV_PASSWORD'));
$dav = new Provider(getenv('DAV_URL'), $http);

foreach ($dav->calendars()->get() as $calendar) {
    echo "$calendar->name ($calendar->id)" . PHP_EOL;
}
```

## Чтение и запись

Выберите календарь из предыдущего списка, в который можно добавлять встречи. Передайте его ID целиком.

```bash
read -rp 'ID календаря для записи ' DAV_CALENDAR_ID
export DAV_CALENDAR_ID
```

Следующий пример создаёт одну встречу при каждом запуске. Укажите тот же сервер и те же учётные данные, что и при получении списка.

```php
<?php

use AiphraCore\CalDav\{BasicAuth, Client};
use AiphraCore\CalDav\Event\EditableEventQuery;
use AiphraCore\Http\CurlClient;
use AiphraCore\Sources\CalendarClient;

require __DIR__ . '/vendor/autoload.php';

$http = new BasicAuth(new CurlClient(), getenv('DAV_LOGIN'), getenv('DAV_PASSWORD'));
$driver = new Client($http, getenv('DAV_URL'));
$dav = new CalendarClient($driver, EditableEventQuery::class);
$calendar = $dav->calendar(getenv('DAV_CALENDAR_ID'));
$start = new DateTimeImmutable('tomorrow 11:00', new DateTimeZone('Europe/Moscow'));

$event = $calendar->events()->set([
    'title' => 'Проверка CalDAV',
    'start' => $start,
    'end' => $start->modify('+30 minutes'),
])->add();

echo $event->id . PHP_EOL;
```

Второй аргумент `CalendarClient` указывает класс запроса событий. Для CalDAV это `EditableEventQuery` из пространства имён `AiphraCore\CalDav\Event`. Метод `CalendarClient::editable()` предназначен для [собственных драйверов](../drivers/README.md), реализующих `Reader` и `EventWriter`.

При создании и изменении события драйвер отправляет [PUT](https://www.rfc-editor.org/rfc/rfc4791.html#section-5.3.2), при удалении отправляет `DELETE`. Для изменения и удаления нужна актуальная версия ресурса. Драйвер передаёт сильный ETag в `If-Match`, чтобы сервер мог отклонить запись поверх чужой правки.

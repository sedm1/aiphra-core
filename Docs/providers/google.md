# Google Calendar

[Документация](../README.md) · [События за день](../events/reading.md) · [Запись событий](../events/writing.md)

## Подключение

Модуль `aiphra/google` использует OAuth 2.0. Приложение получает согласие пользователя на доступ к календарю. Aiphra использует выданный приложению токен обновления, чтобы получить краткосрочный токен доступа.

1. В проекте Google Cloud включите [CalDAV API](https://developers.google.com/workspace/calendar/caldav/v2/guide). Для [создания календаря](https://developers.google.com/workspace/calendar/api/v3/reference/calendars/insert) дополнительно включите Google Calendar API.
2. Создайте OAuth-клиент для своего приложения. Укажите адрес возврата, на который приложение получит код авторизации. Сохраните `client_id` и `client_secret`.
3. Проведите пользователя через [авторизацию Google](https://developers.google.com/identity/protocols/oauth2/web-server) с `access_type=offline`. Выберите [область доступа](https://developers.google.com/workspace/calendar/api/auth) под нужные операции. Полный пример с созданием календаря работает с `https://www.googleapis.com/auth/calendar`. Это широкий доступ, для чтения запрашивайте только необходимые права.
4. Обменяйте код на токены в приложении и сохраните `refresh_token`. Google может выдать его только при первом согласии. При повторном входе сохраните прежний токен, если нового в ответе нет.
5. Откройте настройки основного календаря в Google Calendar. В разделе интеграции скопируйте идентификатор календаря. Для личного аккаунта он обычно совпадает с адресом почты.

### Параметры примеров

| Переменная | Значение |
| --- | --- |
| `GOOGLE_CLIENT_ID` | Идентификатор OAuth-клиента |
| `GOOGLE_CLIENT_SECRET` | Секрет того же клиента |
| `GOOGLE_REFRESH_TOKEN` | Токен обновления от пользователя для этого клиента |
| `GOOGLE_CALENDAR_ID` | ID основного календаря, по которому провайдер находит аккаунт |

Выполните блок в Bash и введите значения по запросу. Секрет и токен не отображаются при вводе.

```bash
read -rp 'Client ID Google ' GOOGLE_CLIENT_ID
read -rsp 'Секрет клиента ' GOOGLE_CLIENT_SECRET && echo
read -rsp 'Токен обновления ' GOOGLE_REFRESH_TOKEN && echo
read -rp 'ID основного календаря ' GOOGLE_CALENDAR_ID
export GOOGLE_CLIENT_ID GOOGLE_CLIENT_SECRET GOOGLE_REFRESH_TOKEN GOOGLE_CALENDAR_ID
```

Переменные действуют в текущем терминале и запущенных из него процессах. В приложении используйте его хранилище конфигурации и данные авторизованного пользователя.

## Список календарей

Сохраните блок целиком в `example.php` рядом с `composer.json` и запустите `php example.php`. Пример только читает данные.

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

Для подключения нужен ID основного календаря. Метод `calendar()` принимает ID любого календаря из списка. Это позволяет выбрать другой календарь того же аккаунта без повторной авторизации. Отдельно запрашивать список перед каждым чтением не требуется.

## Создание календаря

При каждом запуске этот пример создаёт отдельный календарь «Работа». Вывод содержит его название и ID. Повторный запуск может создать ещё один календарь с тем же названием.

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

$work = $google->calendars()->set([
    'name' => 'Работа',
    'timezone' => 'Europe/Moscow',
])->add();

echo "$work->name ($work->id)" . PHP_EOL;
```

Создание календаря проходит через REST API. Список календарей и операции с событиями используют CalDAV. Преобразование ID в адрес CalDAV выполняет провайдер, поэтому передавайте полученный ID без ручной сборки URL.

### Если подключение не удалось

* При ошибке получения токена проверьте, что `refresh_token` выдан тому же OAuth-клиенту и доступ пользователя не отозван.
* Если чтение работает, а создание календаря завершается ошибкой, проверьте Google Calendar API и выданные права.
* Если доступны не все календари, проверьте настройки доступа и список календарей, которые аккаунт предоставляет через CalDAV.

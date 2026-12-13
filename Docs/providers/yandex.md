# Второй календарь для импорта

[Документация](../README.md) · [Импорт из Google Calendar](../sync/README.md)

Для переноса событий из Google в Яндекс понадобятся два отдельных подключения. Этот раздел описывает подключение получателя через `aiphra/yandex`.

## Доступ к Яндекс Календарю

В Яндекс ID создайте [пароль приложения для Календаря](https://yandex.ru/support/yandex-360/customers/calendar/web/ru/data-exchange/synchronization/sync-desktop). Укажите логин владельца календаря и этот пароль. Провайдер использует их при обращении по HTTPS к серверу CalDAV Яндекса.

```bash
read -rp 'Логин Яндекса ' YANDEX_LOGIN
read -rsp 'Пароль приложения для Календаря ' YANDEX_APP_PASSWORD && echo
export YANDEX_LOGIN YANDEX_APP_PASSWORD
```

## Выбор получателя

Сохраните блок целиком в `example.php` рядом с `composer.json` и запустите `php example.php`. Скрипт выведет названия и ID доступных календарей. Данные не изменятся.

```php
<?php

use AiphraCore\Providers\YandexCalendar\Provider as YandexCalendar;

require __DIR__ . '/vendor/autoload.php';

$yandex = new YandexCalendar(getenv('YANDEX_LOGIN'), getenv('YANDEX_APP_PASSWORD'));

foreach ($yandex->calendars()->get() as $calendar) {
    echo "$calendar->name ($calendar->id)" . PHP_EOL;
}
```

Скопируйте ID нужного календаря целиком, включая завершающий `/`, если он присутствует. Для первой проверки удобно выбрать пустой тестовый календарь, в котором разрешено создавать события.

```bash
read -rp 'ID календаря получателя ' YANDEX_CALENDAR_ID
export YANDEX_CALENDAR_ID
```

Провайдер Яндекса читает, создаёт, изменяет и удаляет события через CalDAV. В общей подписке у пользователя могут быть права только на чтение. В этом случае её можно использовать как источник. Попытка записать в неё данные зависит от [прав конкретного календаря](../sync/execution.md).

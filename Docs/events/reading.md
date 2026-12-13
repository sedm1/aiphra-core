# Расписание и фильтры

[Документация](../README.md) · [Изменение и удаление](writing.md)

Один календарь и список календарей читаются разными запросами. Если ID известен, можно сразу выбрать календарь через `calendar()`. Обращение к источнику происходит при вызове `get()`.

| Вызов | Результат |
| --- | --- |
| `calendars()->get()` | Массив объектов `Calendar` |
| `calendar($id)->get()` | Один `Calendar` с ID, названием, часовым поясом и известными правами |
| `calendar($id)->events()->get()` | Массив событий выбранного календаря |

[Настройте доступ к Google](../providers/google.md). Каждый блок запускается отдельно из файла `example.php` в корне проекта командой `php example.php`.

## Все встречи за сегодня

```php
<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Providers\GoogleCalendar\OAuthCredentials;
use AiphraCore\Providers\GoogleCalendar\Provider as GoogleCalendar;
use AiphraCore\Queries\DateRange;

require __DIR__ . '/vendor/autoload.php';

$auth = new OAuthCredentials(
    getenv('GOOGLE_CLIENT_ID'),
    getenv('GOOGLE_CLIENT_SECRET'),
    getenv('GOOGLE_REFRESH_TOKEN'),
);
$calendarId = getenv('GOOGLE_CALENDAR_ID');
$google = new GoogleCalendar($auth, $calendarId);
$zone = new DateTimeZone('Europe/Moscow');
$google->setTimezone($zone);

$today = new DateTimeImmutable('today', $zone);
$day = new DateRange($today, $today->modify('+1 day'));
$filter = new Filter('date', Operator::Between, [$day]);

$events = $google->calendar($calendarId)->events()->setFilters($filter)->get();

foreach ($events as $event) {
    $time = $event->allDay ? 'Весь день' : $event->start->format('d.m H:i');
    echo "$time  $event->title" . PHP_EOL;
}
```

`DateRange` включает начальную границу и исключает конечную. Если встреча закончилась ровно в полночь, она не попадёт в расписание следующего дня. Событие с 23:30 до 00:30 попадёт в оба дня. Для события с совпадающими началом и концом ядро проверит попадание самого момента в период.

Поле `date` проверяет пересечение события с периодом. Поле `start` проверяет только начало. Например, чтобы получить встречи, которые начинаются сегодня, замените `'date'` на `'start'`. Для недели укажите начало недели и его смещение на `+7 days`.

Для повторяющихся встреч задавайте конечный период. Он ограничивает выборку повторений. При смене часового пояса границы дня и пояс отображения событий должны соответствовать задаче приложения.

## Несколько условий

Следующий запрос выбирает на ближайшие семь дней события, в названии которых есть «Планёрка» или «Отчёт». В ответе будет до десяти событий.

```php
<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Providers\GoogleCalendar\OAuthCredentials;
use AiphraCore\Providers\GoogleCalendar\Provider as GoogleCalendar;
use AiphraCore\Queries\DateRange;

require __DIR__ . '/vendor/autoload.php';

$auth = new OAuthCredentials(
    getenv('GOOGLE_CLIENT_ID'),
    getenv('GOOGLE_CLIENT_SECRET'),
    getenv('GOOGLE_REFRESH_TOKEN'),
);
$calendarId = getenv('GOOGLE_CALENDAR_ID');
$google = new GoogleCalendar($auth, $calendarId);
$from = new DateTimeImmutable('today', new DateTimeZone('Europe/Moscow'));
$week = new DateRange($from, $from->modify('+7 days'));

$events = $google->calendar($calendarId)->events()->setFilters([
    new Filter('date', Operator::Between, [$week]),
    [
        new Filter('title', Operator::Contains, ['Планёрка']),
        new Filter('title', Operator::Contains, ['Отчёт']),
    ],
])->limit(10)->get();

foreach ($events as $event) {
    echo "$event->id  $event->title" . PHP_EOL;
}
```

Условия верхнего уровня объединяются через И. Внутри вложенного массива достаточно одного совпадения. Повторный `setFilters()` заменяет предыдущие условия и возвращает новый запрос. Исходный запрос остаётся без изменений.

| Оператор | Что проверяет |
| --- | --- |
| `Equals` | Точное совпадение, например ID одной встречи |
| `In` | Значение входит в список, например список ID |
| `Contains` | Строка содержит подстроку с учётом регистра |
| `Has` | Массив содержит элемент, например адрес участника |
| `Between` | Дата входит в период или событие пересекается с ним для поля `date` |

В третий аргумент `Filter` передаётся массив даже для одного значения. Кроме имён полей допустимы элементы перечисления `AiphraCore\CalDav\Field\EventField`. Например, `EventField::Title` соответствует `'title'`.

## Что возвращает источник

У события есть `id`, `title`, `start`, `end`, `allDay`, `description` и `location`. Время представлено объектами `DateTimeImmutable`. Статус `status` и список участников `attendees` зависят от источника. Значение `[]` у участников означает, что список пуст. Значение `null` означает, что данных нет.

Драйвер может заранее сократить выборку на сервере. Ядро проверяет точное совпадение, применяет дополнительное условие `guard()`, затем `offset()` и `limit()`. Если данных для проверки условия не хватает и от него зависит результат, запрос завершится с `UnsupportedFilterException`.

`limit(10)` ограничивает число возвращаемых записей. Сервер может прислать больше событий, а порядок выдачи зависит от источника. При `limit(0)` ядро возвращает пустой массив без запроса к источнику.

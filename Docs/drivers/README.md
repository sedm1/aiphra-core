# Собственный календарь

[Документация](../README.md) · [Драйвер MySQL](mysql.md) · [Синхронизация](../sync/README.md)

Приложение может хранить события в собственных таблицах, получать их из внутреннего API или держать в памяти. Для Aiphra каждое такое подключение начинается с драйвера. Это класс приложения, который читает данные источника и возвращает их в виде объектов `Calendar` и `Event`.

## Первый запуск без базы данных

В репозитории есть [полный класс MemoryDriver](../examples/memory/MemoryDriver.php). Он создаёт пустые календари с переданными ID и хранит события до завершения PHP. Класс подключается явно, в состав пакета `aiphra/core` он не входит.

Сохраните код в `example.php` в корне репозитория и выполните `php example.php`. Для этого примера достаточно `composer install`. В результате появится строка `10:00  Планёрка`.

```php
<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Queries\DateRange;
use AiphraCore\Sources\CalendarClient;
use Example\Calendar\MemoryDriver;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/Docs/examples/memory/MemoryDriver.php';

$driver = new MemoryDriver(['work']);
$local = CalendarClient::editable($driver);
$calendar = $local->calendar('work');

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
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
```

`$driver` здесь является экземпляром `MemoryDriver`. Конструктор создаёт календарь с ID `work`. Метод `CalendarClient::editable()` подключает к этому драйверу стандартные запросы чтения и записи. Переменная `$filter` ограничивает выборку сегодняшним днём. После подключения вызовы совпадают с [примером для Google Calendar](../events/reading.md).

## Что должен реализовать драйвер

Интерфейсы находятся в пространстве имён `AiphraCore\Sources`.

| Интерфейс | Метод | Что делает драйвер |
| --- | --- | --- |
| `Reader` | `calendars()` | Возвращает доступные пользователю календари |
| `Reader` | `calendar($id)` | Проверяет доступ и возвращает один `Calendar` |
| `Reader` | `events($calendarId, $selection)` | Возвращает подходящие для дальнейшей проверки объекты `Event` |
| `EventWriter` | `createEvent($calendarId, $data)` | Создаёт запись и возвращает событие с ID источника |
| `EventWriter` | `updateEvent($calendarId, $current, $data)` | Обновляет выбранную версию события и возвращает новую |
| `EventWriter` | `deleteEvent($calendarId, $current)` | Удаляет выбранную версию события |
| `EventWriteValidator` | `validateEvent($calendarId, $current, $data)` | Проверяет ограничения хранилища до записи при синхронизации |

Для чтения достаточно `Reader` и `new CalendarClient($driver)`. Для записи через `CalendarClient::editable()` один класс реализует `Reader` и `EventWriter`. Даже если драйвер поддерживает запись, обычный конструктор без второго аргумента предоставляет только чтение.

`EventWriteValidator` необязателен. При создании у него нет текущего события, при удалении нет новых данных. Проверка не должна изменять хранилище. Повторите её при записи, поскольку между расчётом и применением плана состояние может измениться.

## Как проходит чтение

1. Метод `events()` получает объект `Selection`. Если хранилище поддерживает отбор по ID или периоду, используйте `candidateIds()` и `candidateRange()`. Значение `null` означает отсутствие ограничения. Пустой массив ID означает, что подходящих записей нет.
2. Драйвер возвращает все возможные совпадения. Допустимо вернуть генератор и читать источник постранично. Применённый слишком рано `LIMIT` может отсечь подходящие записи.
3. Ядро проверяет точные фильтры, `guard()`, смещение и лимит. При запросе без условий для синхронизации нужен полный список. Если чтение прервалось, выбросите исключение. Пустой список после ошибки может привести к ошибочному удалению данных в режиме зеркала.

## Как проходит запись

Ядро формирует `AiphraCore\Objects\Events\EventData` с полным набором полей. При редактировании пропущенные значения берутся из текущего события. Проверка владельца, прав и версии записи остаётся в драйвере.

Сведения о версии можно сохранить в `nativeData` и при следующем изменении прочитать через `Event::native()`. Сбой хранилища при записи передавайте как исключение библиотеки, например `ProviderException`. Тогда `edit()` и `del()` смогут вернуть ошибку по ID в `failed`.

Если права известны, передайте `EventPermissions` в параметр `eventPermissions` объекта `Calendar`. Три флага `create`, `update` и `delete` отражают разные действия. При отсутствии сведений оставьте `null`. Подробнее о [проверках перед записью](../sync/execution.md).

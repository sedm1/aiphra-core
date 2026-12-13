# Как сравниваются события

[Документация](../README.md) · [Режимы синхронизации](README.md) · [Минимум изменений](minimum.md)

## Когда две записи считаются одной встречей

По умолчанию `Difference::key()` строит ключ из четырёх значений.

| Поле | Правило |
| --- | --- |
| Название | Точное совпадение, включая регистр и пробелы |
| Начало и конец встречи со временем | Совпадение моментов с точностью до микросекунды независимо от пояса отображения |
| Начало и конец события на весь день | Совпадение календарных дат, последняя дата исключается |
| Признак `allDay` | Должен совпадать у всех копий |

Встречи с началом в 10:00 по Москве и 07:00 UTC могут совпасть. Если одна встреча длится полчаса, а вторая занимает час, ключи будут разными. ID поставщика непригоден для общего ключа, поскольку при копировании получатель присваивает записи свой ID.

Описание и место входят в `Difference::version()`. Если они отличаются, у встречи несколько версий с одним ключом. Пустое место и `null` при таком сравнении равнозначны.

## Как влияет изменение в одном календаре

* **Переименование или перенос.** Меняется ключ. При объединении оба варианта могут появиться в обоих календарях.
* **Удаление.** Если осталась хотя бы одна копия, `merge()` восстановит остальные. Удаление в источнике распространится на получателей только при зеркалировании. Пустой доступный источник в режиме зеркала означает удаление всех событий выбранной области у получателя.
* **Смена переговорной.** Ключ сохраняется. Обычные `import()` и `merge()` оставляют существующие записи как есть. Для добавления недостающей копии при объединении берётся первый участник с таким ключом в порядке подключения.
* **Два совпадения в одном календаре.** Повтор ключа или ID создаёт проблему `duplicate`. Библиотека не выбирает произвольную запись.

## Сравнение и выбор версии

Пример создаёт три календаря в памяти. В двух указана переговорная 1, в третьем переговорная 2. У всех встреч разные ID. Сначала скрипт проверяет, не пропущены ли встречи. Затем `Difference::majority` выбирает самую распространённую версию.

Сохраните код в `example.php` в корне репозитория и запустите `php example.php`. Используется [драйвер в памяти](../examples/memory/MemoryDriver.php). Внешние подключения не нужны.

```php
<?php

use AiphraCore\Sync\{Difference, Synchronizer};
use AiphraCore\Sources\CalendarClient;
use Example\Calendar\MemoryDriver;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/Docs/examples/memory/MemoryDriver.php';

$rooms = ['work' => 'Переговорная 1', 'team' => 'Переговорная 1', 'home' => 'Переговорная 2'];
$driver = new MemoryDriver(array_keys($rooms));
$client = CalendarClient::editable($driver);
$start = new DateTimeImmutable('tomorrow 10:00', new DateTimeZone('UTC'));
$calendars = [];

foreach ($rooms as $name => $room) {
    $calendars[$name] = $client->calendar($name);
    $calendars[$name]->events()->set([
        'title' => 'Планёрка',
        'start' => $start,
        'end' => $start->modify('+30 minutes'),
        'location' => $room,
    ])->add();
}

$sync = new Synchronizer($calendars);
$diff = $sync->diff();
if ($diff->issues) {
    throw new RuntimeException($diff->issues[0]->problem->value);
}
echo 'Пропущено встреч ' . count($diff->missingIn('home')) . PHP_EOL;

$plan = $sync->merge(unify: Difference::majority(...));
if (!$plan->canApply()) {
    throw new RuntimeException($plan->issues[0]->problem->value);
}
echo 'Изменений ' . $plan->minimum() . PHP_EOL;

$result = $sync->apply($plan);
if (!$result->successful()) {
    throw new RuntimeException($result->issues[0]->problem->value);
}
echo $calendars['home']->events()->get()[0]->location . PHP_EOL;
```

Пример выведет `Пропущено встреч 0`, `Изменений 1` и `Переговорная 1`. Если две версии набрали одинаковое наибольшее число голосов, `majority` вернёт `null`. План остановится с причиной `conflict`.

## Правила приложения

Настройки можно задавать независимо друг от друга.

| Параметр | Как используется |
| --- | --- |
| `key` в конструкторе | Получает один `Event` и возвращает непустую строку. Ключ должен воспроизводиться у получателя после записи |
| `include` в конструкторе | Получает группу копий по именам календарей и возвращает `bool`. Решение относится сразу ко всей группе |
| `into` в `merge()` | Ограничивает список получателей. Остальные участники остаются источниками |
| `unify` в `merge()` | Получает копии по именам участников и возвращает имя календаря с нужной версией либо `null` при конфликте |

### Ограничение области

Следующий пример планирует перенос в архив одиночных встреч без участников. У записей с разным регистром названия будет общий ключ для латинских букв. Для кириллицы вместо `strtolower()` можно использовать `mb_strtolower()` при наличии `mbstring`. Отбор исключает всю группу, если хотя бы одна копия не соответствует условиям.

```php
<?php

use AiphraCore\Enums\EventStatus;
use AiphraCore\Objects\Events\{Event, RecurrentEvent};
use AiphraCore\Sync\Synchronizer;
use AiphraCore\Sources\CalendarClient;
use Example\Calendar\MemoryDriver;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/Docs/examples/memory/MemoryDriver.php';

$driver = new MemoryDriver(['work', 'archive']);
$client = CalendarClient::editable($driver);
$work = $client->calendar('work');
$archive = $client->calendar('archive');
$start = new DateTimeImmutable('tomorrow 10:00', new DateTimeZone('UTC'));

foreach (['work' => 'Review', 'archive' => 'review'] as $id => $title) {
    $client->calendar($id)->events()->set([
        'title' => $title,
        'start' => $start,
        'end' => $start->modify('+30 minutes'),
    ])->add();
}

$sync = new Synchronizer(
    ['work' => $work, 'archive' => $archive],
    key: static fn (Event $event): string => serialize([
        strtolower($event->title), $event->allDay,
        $event->start->format($event->allDay ? 'Y-m-d' : 'U.u'),
        $event->end->format($event->allDay ? 'Y-m-d' : 'U.u'),
    ]),
    include: static fn (array $copies): bool => array_all($copies, static fn (Event $event): bool =>
        !$event instanceof RecurrentEvent && $event->attendees === []
        && ($event->status ?? EventStatus::Confirmed) === EventStatus::Confirmed),
);
$plan = $sync->merge(into: ['archive']);
if (!$plan->canApply()) {
    throw new RuntimeException($plan->issues[0]->problem->value);
}
echo 'Добавлений ' . $plan->minimum() . PHP_EOL;
```

Результат `Добавлений 0` означает, что встреча уже есть в архиве. Сравнение через `key` влияет на группировку. При явном выравнивании версий или зеркалировании название по-прежнему сравнивается целиком.

Условие `attendees === []` намеренно пропускает только события с заведомо пустым списком участников. Если источник возвращает `null`, состав участников неизвестен. Исключённая группа не участвует и в удалениях при зеркалировании. Проверка повторяющихся ключей в одном календаре происходит до вызова `include`.

# Права, применение плана и ошибки

[Документация](../README.md) · [Синхронизация](README.md) · [Сравнение событий](matching.md)

## Когда проверяются права

1. `Synchronizer` проверяет состав группы. Если участников меньше двух, имена некорректны или в списке есть одинаковые подключения к одному календарю, конструктор выбросит `InvalidConfigurationException`. Некорректный выбор получателей также отклоняется до запросов.
2. Библиотека читает метаданные и события. При ошибке чтения план не применяется. `import()` и `mirror()` читают источник и перечисленных получателей. `merge()` и `diff()` рассматривают всю группу.
3. Для каждой операции библиотека проверяет, поддерживает ли получатель запись, разрешено ли действие и можно ли перенести данные. Одна ошибка блокирует весь план до первой записи.
4. Перед применением непустого плана библиотека повторно читает календари, проверяет операции и сравнивает текущее состояние с сохранённым. При изменении значимых данных нужно заново построить план.

Права проверяются для конкретных действий. Календарь только для чтения может быть источником. Если при объединении он уже содержит все встречи и менять их не требуется, само его присутствие не блокирует план.

`Calendar::eventPermissions` содержит независимые флаги `create`, `update` и `delete`. При работе через CalDAV библиотека использует сведения о правах коллекции, если сервер их передал. Конкретный ресурс может иметь дополнительные ограничения.

Если права неизвестны, по умолчанию достаточно поддержки нужных операций провайдером. Параметр `requireKnownPermissions: true` требует явного разрешения на каждое запланированное действие. Окончательное решение при записи остаётся за источником.

## Получатель только для чтения

Сохраните блок в `example.php` в корне репозитория и выполните `php example.php`. Скрипт использует [локальный драйвер](../examples/memory/MemoryDriver.php). Один получатель поддерживает запись, второй открыт только для чтения. В результате оба останутся пустыми.

```php
<?php

use AiphraCore\Sync\Synchronizer;
use AiphraCore\Sources\CalendarClient;
use Example\Calendar\MemoryDriver;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/Docs/examples/memory/MemoryDriver.php';

$driver = new MemoryDriver(['work', 'home', 'archive']);
$writer = CalendarClient::editable($driver);
$reader = new CalendarClient($driver);
$work = $writer->calendar('work');
$home = $writer->calendar('home');
$archive = $reader->calendar('archive');

$start = new DateTimeImmutable('tomorrow 10:00', new DateTimeZone('UTC'));
$work->events()->set([
    'title' => 'Планёрка',
    'start' => $start,
    'end' => $start->modify('+30 minutes'),
])->add();

$sync = new Synchronizer(['work' => $work, 'home' => $home, 'archive' => $archive]);
$plan = $sync->import('work', ['home', 'archive']);

foreach ($plan->issues as $issue) {
    echo $issue->calendar . '  ' . $issue->problem->value . PHP_EOL;
}
echo 'Можно применить ' . ($plan->canApply() ? 'да' : 'нет') . PHP_EOL;
echo 'В домашнем календаре ' . count($home->events()->get()) . PHP_EOL;
echo 'В архиве ' . count($archive->events()->get()) . PHP_EOL;
```

Причина отказа в примере будет `archive  read_only`. Для такого плана `minimum()` вернёт `null`. Ноль означает, что план выполним и изменения не нужны.

## Зеркало с подтверждением удаления

Режим `mirror()` переносит недостающие записи, исправляет различающиеся поля и удаляет лишние события у получателя. Проверьте полноту источника. Успешно прочитанный пустой календарь приведёт к удалению всех событий выбранной области у получателя.

Этот случай можно проверить в памяти. Скрипт создаёт пустой источник и архив с одной пробной записью. После отказа без подтверждения он проверяет, что в плане только одно ожидаемое удаление, и разрешает его. Реальные календари не подключаются.

```php
<?php

use AiphraCore\Sync\{Action, Problem, Synchronizer};
use AiphraCore\Sources\CalendarClient;
use Example\Calendar\MemoryDriver;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/Docs/examples/memory/MemoryDriver.php';

$driver = new MemoryDriver(['work', 'archive']);
$client = CalendarClient::editable($driver);
$archive = $client->calendar('archive');
$start = new DateTimeImmutable('tomorrow 10:00', new DateTimeZone('UTC'));
$test = $archive->events()->set([
    'title' => 'Пробная запись',
    'start' => $start,
    'end' => $start->modify('+30 minutes'),
])->add();

$sync = new Synchronizer(['work' => $client->calendar('work'), 'archive' => $archive]);
$plan = $sync->mirror('work', 'archive');
if (!$plan->canApply() || count($plan) !== 1 || $plan->count(Action::Delete) !== 1
    || $plan->operations[0]->before?->id !== $test->id) {
    throw new RuntimeException('Неожиданный план.');
}

$blocked = $sync->apply($plan);
if (($blocked->issues[0]->problem ?? null) !== Problem::DeleteConfirmation) {
    throw new RuntimeException('Ожидался запрос подтверждения.');
}
echo 'До подтверждения ' . count($archive->events()->get()) . PHP_EOL;

$result = $sync->apply($plan, allowDeletes: true);
if (!$result->successful()) {
    throw new RuntimeException($result->issues[0]->problem->value);
}
echo 'После подтверждения ' . count($archive->events()->get()) . PHP_EOL;
```

Результат будет `До подтверждения 1` и `После подтверждения 0`. Проверка `canApply()` не заменяет подтверждение удаления. Отказ из-за отсутствия подтверждения позволяет повторить вызов с тем же планом. После начала применения план одноразовый и привязан к создавшему его экземпляру `Synchronizer`.

## Причины остановки

| Код `Problem` | Что произошло | Что проверить |
| --- | --- | --- |
| `read_failed` | Не удалось прочитать данные | Соединение, доступ, полноту ответа драйвера |
| `duplicate` | Повторился ID или ключ события в одном календаре | Дубли записей и точность ключа |
| `read_only` | Запрос получателя не поддерживает запись | Способ подключения и состав получателей |
| `forbidden` | Известные права запрещают действие | Конкретное право на создание, изменение или удаление |
| `unknown_permissions` | В строгом режиме не удалось установить права | Метаданные календаря и реализацию драйвера |
| `unsupported` | Данные нельзя перенести с текущими ограничениями | Тип события, участников, статус, точность дат, ограничения драйвера и непустые ключи |
| `conflict` | Не удалось однозначно выбрать версию | Функцию `unify` и различия между копиями |
| `stale_plan` | Изменились данные, план уже использован или принадлежит другому экземпляру | Создать новый план по текущему содержимому |
| `delete_confirmation` | Запланировано удаление без явного согласия | Проверить источник и каждое удаление |
| `write_failed` | Источник не подтвердил операцию | Обновить данные и проверить, состоялась ли запись |

## Если часть изменений уже записана

`apply()` возвращает `Result`. Метод `successful()` показывает, завершился ли запуск без ошибок. Свойство `succeeded` содержит подтверждённые операции, `issues` перечисляет причины остановки, а `skipped` показывает число пропущенных операций.

Для каждой проблемы доступны `problem` и, если известны, `calendar`, `eventId`, `operation` и исходное исключение `error`. Индексы `succeeded` и `operation` соответствуют позициям в `Plan::operations`. У операции есть получатель `target`, источник `source`, действие `action` и значения `before` и `after`.

Общей транзакции между сервисами нет. Выполнение останавливается после первой ошибки записи, уже выполненные операции сохраняются. Удаления идут последними. При обрыве связи запрос мог выполниться на сервере. Перед повтором перечитайте календари и рассчитайте новый план. Параллельные запуски записи в те же календари стоит разделять на уровне приложения.

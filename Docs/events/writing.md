# Создание, изменение и удаление событий

[Документация](../README.md) · [Чтение и фильтры](reading.md)

Вызов `set()` задаёт значения для записи и возвращает новый запрос. Вызов `setFilters()` указывает, к каким событиям относится изменение. Данные записываются при вызове `add()`, `edit()` или `del()`.

[Настройте доступ к Google](../providers/google.md). Каждый блок запускается отдельно из файла `example.php` в корне проекта командой `php example.php`.

## Перенос встречи на час

Сценарий создаст встречу на завтра в 11:00, перенесёт её на 12:00 и выведет ID и новое время. Запись останется в календаре. Для изменения выбран ID только что созданного события, поэтому встречи с таким же названием не затрагиваются.

```php
<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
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
$zone = new DateTimeZone('Europe/Moscow');
$google->setTimezone($zone);
$events = $google->calendar($calendarId)->events();
$start = new DateTimeImmutable('tomorrow 11:00', $zone);

$meeting = $events->set([
    'title' => 'Обсуждение макетов',
    'start' => $start,
    'end' => $start->modify('+30 minutes'),
])->add();

$byId = new Filter('id', Operator::Equals, [$meeting->id]);
$result = $events->setFilters($byId)->set([
    'start' => $meeting->start->modify('+1 hour'),
    'end' => $meeting->end->modify('+1 hour'),
])->edit();

if ($result->failed) {
    throw array_first($result->failed);
}
$updated = $result->succeeded[$meeting->id] ?? throw new RuntimeException('Встреча не найдена.');
echo $updated->id . '  ' . $updated->start->format('H:i') . PHP_EOL;
```

Для создания нужны название, начало и конец. При изменении достаточно указать только изменённые поля. Например, если передать только название, время встречи сохранится. Пропущенное поле и `null` оставляют значение как есть. Пустая строка очищает описание или место. Вызов `edit()` без изменений только прочитает выборку.

## Событие на весь день и его удаление

Этот пример создаёт временную запись на завтрашний день и удаляет её по полученному ID. Другие события не выбираются. Если удаление завершится ошибкой, ID созданной записи останется в выводе.

```php
<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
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
$events = $google->calendar($calendarId)->events();
$day = new DateTimeImmutable('tomorrow', new DateTimeZone('Europe/Moscow'));

$event = $events->set([
    'title' => 'Проверка календаря',
    'start' => $day,
    'end' => $day->modify('+1 day'),
    'allDay' => true,
])->add();
echo $event->id . PHP_EOL;

$byId = new Filter('id', Operator::Equals, [$event->id]);
$result = $events->setFilters($byId)->del();
if ($result->failed) {
    throw array_first($result->failed);
}
echo isset($result->succeeded[$event->id]) ? "Событие удалено\n" : "Событие не найдено\n";
```

Для события на весь день начало и конец приходятся на полночь. Конечная дата исключается. Один день задаётся двумя соседними датами. Драйвер CalDAV требует положительную длительность с точностью до секунды и не поддерживает изменение `allDay` у существующего события.

## Результат записи

* `add()` возвращает созданное событие с ID от источника.
* `edit()` и `del()` возвращают `EventMutationResult`. В `succeeded` находятся изменённые или удалённые события, в `failed` хранятся ошибки. Оба массива индексируются по ID.
* Когда ни одно событие не подходит, оба массива могут оказаться пустыми. Проверяйте присутствие нужного ID в `succeeded`.
* Ошибка подготовки запроса, чтения или проверки фильтра может вызвать исключение до получения результата. Общий базовый класс ошибок библиотеки называется `AiphraCore\Exceptions\AiphraCoreException`.

При массовой операции фильтры, смещение и лимит определяют выборку. Всегда задавайте границы изменения. В частности, собственный драйвер через `CalendarClient::editable()` требует фильтр или лимит для удаления и непустой правки. Для одной встречи используйте её ID.

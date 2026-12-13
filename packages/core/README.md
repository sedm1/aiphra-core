# Собственный источник в Aiphra Core

Для чтения данных реализуйте интерфейс `AiphraCore\Sources\Reader`. Чтобы включить запись, реализуйте в том же классе `AiphraCore\Sources\EventWriter`. Для этого достаточно PHP 8.5 или новее и пакета `aiphra/core`. Схема БД, авторизация и SQL остаются в приложении.

| Метод драйвера | Что он делает |
|---|---|
| `calendars(): iterable` | Возвращает доступные объекты `Calendar` |
| `calendar(string $id): Calendar` | Проверяет доступ и возвращает метаданные одного календаря |
| `events(string $calendarId, Selection $selection): iterable` | Читает кандидатов в виде `Event`. Можно возвращать генератор |
| `createEvent(string $calendarId, EventData $data): Event` | Создаёт запись и возвращает её с локальным ID |
| `updateEvent(string $calendarId, Event $current, EventData $data): Event` | Проверяет исходную версию и обновляет общие поля |
| `deleteEvent(string $calendarId, Event $current): void` | Удаляет выбранную версию записи |

## Чтение из собственного источника

Сохраните пример в `example.php` рядом с `composer.json` приложения, где установлен `aiphra/core`. Запустите `php example.php`. Для примера используется драйвер с одним календарём и одной встречей. Внешние подключения не требуются.

```php
<?php

use AiphraCore\Exceptions\ResourceNotFoundException;
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\Event;
use AiphraCore\Queries\Selection;
use AiphraCore\Sources\{CalendarClient, Reader};

require __DIR__ . '/vendor/autoload.php';

$driver = new class implements Reader {
    /**
     * Перечислить доступные календари.
     */
    public function calendars(): iterable {
        yield $this->calendar('work');
    }

    /**
     * Прочитать один календарь.
     */
    public function calendar(string $id): Calendar {
        if ($id !== 'work') {
            throw new ResourceNotFoundException('Календарь не найден.');
        }

        return new Calendar($id, 'Работа', 'Europe/Moscow');
    }

    /**
     * Передать события ядру для проверки условий запроса.
     */
    public function events(string $calendarId, Selection $selection): iterable {
        $this->calendar($calendarId);
        $start = new DateTimeImmutable('today 10:00', new DateTimeZone('Europe/Moscow'));

        yield new Event('1', 'Планёрка', $start, $start->modify('+30 minutes'));
    }
};

$client = new CalendarClient($driver);
foreach ($client->calendar('work')->events()->get() as $event) {
    echo $event->start->format('H:i') . "  $event->title" . PHP_EOL;
}
```

Скрипт выведет `10:00  Планёрка`. В приложении эти же методы могут читать таблицы MySQL. В репозитории в `Docs/drivers/mysql.md` приведён полный пример с таблицами, драйвером и запросами на запись.

Обычный `new CalendarClient($driver)` открывает только чтение даже для драйвера с записью. Собственные классы запросов по-прежнему можно передавать вторым аргументом конструктора. Для участия в синхронизации в роли получателя такой запрос реализует `AiphraCore\Queries\EventMutations`.

## Контракт чтения и записи

- В `events()` можно использовать `candidateIds()` и `candidateRange()` для предварительного отбора. Полностью вычитывайте страницы источника. Итоговые фильтры, `guard()`, `offset()` и `limit()` применяет ядро. Базовый запрос без условий обязан выдать все доступные события календаря. При сбое выбросите исключение. Возврат пустой или неполной выборки при сбое опасен при зеркалировании.
- В `EventData` приходят заголовок, начало и конец в `DateTimeImmutable`, признак `allDay`, описание и место. Нулевая длительность допустима для одиночного события со временем, если это разрешает источник. Для целого дня границы задаются полуночами, последняя дата исключается.
- В `edit()` пропуск и `null` сохраняют значение. Пустая строка очищает описание или место. Ядро передаёт в драйвер полный набор полей. Пустая правка читает данные без записи.
- Для изменения и удаления через `CalendarClient::editable()` задайте фильтр или лимит. Оба метода возвращают `EventMutationResult` с массивами `succeeded` и `failed` по ID. Преобразуйте ошибки хранилища в наследников `AiphraCoreException`, например `ProviderException`. Проверяйте владельца и ревизию в самом запросе записи, например через `WHERE owner_id = ? AND revision = ?`. Версию можно сохранить в `Event::native()`.
- Если права известны, передайте в `Calendar` параметр `eventPermissions: new EventPermissions(create: true, update: false, delete: false)`. Обе модели находятся в `AiphraCore\Objects\Calendars`. При отсутствии сведений оставьте `null`.
- Необязательный `AiphraCore\Sources\EventWriteValidator` позволяет проверить ограничения источника при расчёте плана синхронизации. Метод `validateEvent(string $calendarId, ?Event $current, ?EventData $data): void` выполняют без записи. При создании отсутствует `$current`, при удалении отсутствует `$data`. Повторяйте необходимые проверки и в методах самого драйвера.

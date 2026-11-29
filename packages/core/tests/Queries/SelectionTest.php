<?php

use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\{UnsupportedFilterException, ValidationException};
use AiphraCore\Filters\Filter;
use AiphraCore\Queries\{DateRange, Selection};
use AiphraCore\Sources\CalendarClient;

require_once __DIR__ . '/../Support/LocalSource.php';

return [
    'Фильтры применяются до пагинации' => static function (): void {
        $source = new LocalReadSource([
            localEvent('no', 'Спринт', []),
            localEvent('one', 'Планёрка', []),
            localEvent('two', 'Демо', ['person@example.test']),
            localEvent('three', 'Другая планёрка', []),
        ]);
        $query = (new CalendarClient($source))->calendar('work')->events();
        $filtered = $query->setFilters([
            new Filter(LocalField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13T10:00:00Z'), new DateTimeImmutable('2026-05-13T12:00:00Z'))]),
            [new Filter(LocalField::Title, Operator::Contains, ['ланёрка']), new Filter(LocalField::Attendees, Operator::Has, ['person@example.test'])],
        ])->offset(1)->limit(1);
        same([], $filtered->limit(0)->get());
        same(0, $source->requests);
        same(['two'], array_column($filtered->get(), 'id'));
        same(3, $source->yieldedEvents);
        same(4, count($query->get()));
    },
    'Ошибка возникает, когда фильтру не хватает данных' => static function (): void {
        $source = new LocalReadSource([localEvent('e', 'Known', null)]);
        $query = (new CalendarClient($source))->calendar('work')->events();
        $attendee = new Filter(LocalField::Attendees, Operator::Has, ['person@example.test']);
        $title = new Filter(LocalField::Title, Operator::Equals, ['Known']);
        same(1, count($query->setFilters([[$attendee, $title]])->get()));
        same([], $query->setFilters([$attendee, new Filter(LocalField::Title, Operator::Equals, ['Other'])])->get());
        raises(UnsupportedFilterException::class, fn () => $query->setFilters($attendee)->get());
    },
    'Поиск по числовому ID сохраняет исходный фильтр' => static function (): void {
        $source = new LocalReadSource([localEvent('123', 'First', []), localEvent('234', 'Second', [])]);
        $events = (new CalendarClient($source))->calendar('work')->events();
        $filter = new Filter(LocalField::Id, Operator::In, [234]);
        $selected = $events->setFilters($filter);
        same(0, $source->requests);
        same(['234'], array_column($selected->get(), 'id'));
        same([234], $filter->value);
    },
    'Адресный поиск пересекает обязательные группы ID' => static function (): void {
        $anyId = [new Filter(LocalField::Id, Operator::Equals, [123]), new Filter(LocalField::Id, Operator::Equals, [234])];
        $requiredId = [new Filter(LocalField::Id, Operator::In, [234, 345])];
        same(['234'], (new Selection([$anyId, $requiredId]))->candidateIds());
        $unbounded = [new Filter(LocalField::Id, Operator::Equals, [123]), new Filter(LocalField::Title, Operator::Equals, ['Second'])];
        same(null, (new Selection([$unbounded]))->candidateIds());
    },
    'Неподходящий оператор даёт пустую выборку' => static function (): void {
        $source = new LocalReadSource([localEvent('123', 'First', []), localEvent('234', 'Second', [])]);
        $events = (new CalendarClient($source))->calendar('work')->events();
        same([], $events->setFilters(new Filter(LocalField::Title, Operator::Has, ['First']))->get());
    },
    'Пагинация отклоняет отрицательные значения' => static function (): void {
        $events = (new CalendarClient(new LocalReadSource([])))->calendar('work')->events();
        raises(ValidationException::class, fn () => $events->offset(-1));
        raises(ValidationException::class, fn () => $events->limit(-1));
    },
];

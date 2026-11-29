<?php

use AiphraCore\CalDav\Client;
use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Enums\{RecurrenceFrequency, Weekday};
use AiphraCore\Exceptions\UnsupportedOperationException;
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Objects\Events\{Event, RecurrentEvent};
use AiphraCore\Providers\CalDav\Provider;
use AiphraCore\Queries\{DateRange, Selection};

return [
    'Вхождения серии доступны по своим ID' => static function (): void {
        $ics = eventIcs('Recurring', extra: "RRULE:FREQ=DAILY;COUNT=3\r\n");
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/recurring.ics', $ics)))
            ->expect('GET', 'https://dav.test/work/recurring.ics', new Response(200, $ics))
            ->expect('GET', 'https://dav.test/work/recurring.ics', new Response(200, $ics, ['etag' => '"v1"']));
        $calendar = (new Provider('https://dav.test/', $http))->calendar('/work/');
        $query = $calendar->events();
        $events = $query->setFilters(new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-14Z'), new DateTimeImmutable('2026-05-16Z'))]))->get();
        same(2, count($events));
        same(true, $events[0]->id !== $events[1]->id);
        same('2026-05-14', $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$events[0]->id]))->get()[0]->start->format('Y-m-d'));
        $driver = new Client($http, 'https://dav.test/');
        $id = $events[0]->id;
        $selection = new Selection([[new Filter(EventField::Id, Operator::Equals, [$id])]]);
        same(true, $driver->deleteEvents('/work/', $selection)->failed[$id] instanceof UnsupportedOperationException);
        $http->done();
    },
    'Вхождения содержат общие сведения о серии' => static function (): void {
        $seriesId = 'https://dav.test/work/series.ics';
        $ics = eventIcs('Series', extra: "RRULE:FREQ=WEEKLY;INTERVAL=2;BYDAY=WE;WKST=MO;UNTIL=20260624T100000Z\r\n"
            . "RDATE:20260514T100000Z\r\nEXDATE:20260527T100000Z\r\n");
        $entries = eventEntry('/work/series.ics', $ics) . eventEntry('/work/ordinary.ics', eventIcs('Ordinary'));
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi($entries))
            ->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/series.ics', $ics)))
            ->expect('GET', $seriesId, new Response(200, $ics))
            ->expect('GET', $seriesId, new Response(200, $ics));
        $calendar = (new Provider('https://dav.test/', $http))->calendar('/work/');
        $query = $calendar->events();
        [$series, $ordinary] = $query->get();
        if (!$series instanceof RecurrentEvent) {
            throw new RuntimeException('Expected a recurring series.');
        }
        same(Event::class, $ordinary::class);
        same($seriesId, $series->id);
        same($seriesId, $series->seriesId);
        same(null, $series->recurrenceId);
        $rule = $series->recurrence ?? throw new RuntimeException('Expected series metadata.');
        same(RecurrenceFrequency::Weekly, $rule->frequency);
        same(2, $rule->interval);
        same(null, $rule->count);
        same('2026-05-13', $rule->start->format('Y-m-d'));
        same('2026-06-24', $rule->until?->format('Y-m-d'));
        same(Weekday::Wednesday, $rule->byDay[0]->weekday);
        same(null, $rule->byDay[0]->ordinal);
        same(Weekday::Monday, $rule->weekStart);
        same('2026-05-14', $rule->additionalDates[0]->start->format('Y-m-d'));
        same(null, $rule->additionalDates[0]->end);
        same('2026-05-27', $rule->excludedDates[0]->format('Y-m-d'));

        $may = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13Z'), new DateTimeImmutable('2026-05-15Z'))]);
        $june = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-06-10Z'), new DateTimeImmutable('2026-06-11Z'))]);
        $events = $query->setFilters([[$may, $june]])->get();
        same(['05-13', '05-14', '06-10'], array_map(static fn (Event $event): string => $event->start->format('m-d'), $events));
        [$first, $second, $third] = $events;
        if (!$first instanceof RecurrentEvent || !$second instanceof RecurrentEvent || !$third instanceof RecurrentEvent) {
            throw new RuntimeException('Expected recurring occurrences.');
        }
        same($seriesId, $second->seriesId);
        same('2026-05-14', $second->recurrenceId?->format('Y-m-d'));
        same(true, $seriesId !== $second->id);
        same(RecurrenceFrequency::Weekly, $first->recurrence?->frequency);
        same($first->recurrence, $second->recurrence);
        same($first->recurrence, $third->recurrence);
        $single = $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$second->id]))->get()[0];
        $master = $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$seriesId]))->get()[0];
        if (!$single instanceof RecurrentEvent || !$master instanceof RecurrentEvent) {
            throw new RuntimeException('Expected recurring detail records.');
        }
        same($second->id, $single->id);
        same($seriesId, $single->seriesId);
        same(RecurrenceFrequency::Weekly, $single->recurrence?->frequency);
        same(null, $master->recurrenceId);
        same(2, $master->recurrence?->interval);
        $http->done();
    },
    'RRULE разбирает номера дней недели и списки чисел' => static function (): void {
        $ics = eventIcs('Series', extra: "RRULE:FREQ=MONTHLY;BYDAY=+1MO,-1FR;BYMONTH=05,06;BYHOUR=09;BYMINUTE=00;BYSETPOS=-1\r\n");
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/series.ics', $ics)));
        [$series] = (new Provider('https://dav.test/', $http))->calendar('/work/')->events()->get();
        if (!$series instanceof RecurrentEvent) {
            throw new RuntimeException('Expected a recurring series.');
        }
        $rule = $series->recurrence ?? throw new RuntimeException('Expected series metadata.');
        same(RecurrenceFrequency::Monthly, $rule->frequency);
        same(1, $rule->interval);
        same(Weekday::Monday, $rule->weekStart);
        same([Weekday::Monday, Weekday::Friday], array_column($rule->byDay, 'weekday'));
        same([1, -1], array_column($rule->byDay, 'ordinal'));
        same([5, 6], $rule->byMonth);
        same([9], $rule->byHour);
        same([0], $rule->byMinute);
        same([-1], $rule->bySetPosition);
        $http->done();
    },
    'Вхождения RDATE сохраняют длительность и порядок дат' => static function (): void {
        $daily = eventIcs('Daily', '20260307T070000Z', '20260307T071500Z', "RRULE:FREQ=DAILY;COUNT=3\r\n");
        $dated = eventIcs('Dated', extra: "RDATE:20260516T100000Z,20260514T100000Z\r\n"
            . "RDATE;TZID=America/New_York:20260514T110000\r\n");
        $http = (new FakeHttp())
            ->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/daily.ics', $daily)))
            ->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/dated.ics', $dated)));
        $query = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        $zone = new DateTimeZone('America/New_York');
        $dst = $query->setFilters(new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-03-08 03:00', $zone), new DateTimeImmutable('2026-03-08 03:30', $zone))]));
        same(['Daily'], array_column($dst->get(), 'title'));
        $days = $query->setFilters(new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-14Z'), new DateTimeImmutable('2026-05-15Z'))]));
        $events = $days->get();
        same(['10:00', '15:00'], array_map(static fn ($event): string => $event->start->format('H:i'), $events));
        $first = $events[0];
        if (!$first instanceof RecurrentEvent) {
            throw new RuntimeException('Expected an explicit occurrence.');
        }
        $rule = $first->recurrence ?? throw new RuntimeException('Expected explicit dates.');
        same(null, $rule->frequency);
        same(null, $rule->interval);
        same(3, count($rule->additionalDates));
        $http->done();
    },
    'RRULE и RDATE объединяются без дублей' => static function (): void {
        $ics = eventIcs('Series', extra: "RRULE:FREQ=DAILY;COUNT=4\r\n"
            . "RDATE:20260514T100000Z,20260517T100000Z,20260517T100000Z,20260518T100000Z\r\n"
            . "EXDATE:20260516T100000Z,20260518T100000Z\r\n");
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/series.ics', $ics)))
            ->expect('GET', 'https://dav.test/work/series.ics', new Response(200, $ics))
            ->expect('GET', 'https://dav.test/work/series.ics', new Response(200, $ics));
        $calendar = (new Provider('https://dav.test/', $http))->calendar('/work/');
        $query = $calendar->events();
        $period = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13Z'), new DateTimeImmutable('2026-05-20Z'))]);
        $events = $query->setFilters($period)->get();
        same(['2026-05-13', '2026-05-14', '2026-05-15', '2026-05-17'], array_map(static fn ($event): string => $event->start->format('Y-m-d'), $events));
        same($events[2]->id, $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$events[2]->id]))->get()[0]->id);
        same($events[3]->id, $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$events[3]->id]))->get()[0]->id);
        $http->done();
    },
    /**
     * Проверить короткий RDATE, который заменяет более длинное вхождение по RRULE,
     * и перенос вхождения с тем же RECURRENCE-ID.
     */
    'Периоды RDATE сохраняют свою длительность' => static function (): void {
        $ics = str_replace('END:VCALENDAR', "BEGIN:VEVENT\r\nUID:test\r\nRECURRENCE-ID:20260515T100000Z\r\n"
            . "DTSTART:20260516T120000Z\r\nDTEND:20260516T130000Z\r\nSUMMARY:Moved\r\nEND:VEVENT\r\nEND:VCALENDAR",
            eventIcs('Series', extra: "RRULE:FREQ=DAILY;COUNT=3\r\nRDATE:20260515T100000Z\r\n"
                . "RDATE;VALUE=PERIOD:20260512T100000Z/PT2H,20260513T100000Z/PT10M,20260514T100000Z/20260514T130000Z\r\n"));
        $response = multi(eventEntry('/work/series.ics', $ics));
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', $response)
            ->expect('REPORT', 'https://dav.test/work/', $response)
            ->expect('REPORT', 'https://dav.test/work/', $response);
        $query = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        $period = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-12T11:00:00Z'), new DateTimeImmutable('2026-05-12T12:00:00Z'))]);
        $events = $query->setFilters($period)->get();
        same(['05-12 12:00'], array_map(static fn ($event): string => $event->end->format('m-d H:i'), $events));
        $period = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13Z'), new DateTimeImmutable('2026-05-17Z'))]);
        $events = $query->setFilters($period)->get();
        same(['Series', 'Series', 'Moved'], array_column($events, 'title'));
        same(['05-13 10:10', '05-14 13:00', '05-16 13:00'], array_map(static fn ($event): string => $event->end->format('m-d H:i'), $events));
        $moved = $events[2];
        if (!$moved instanceof RecurrentEvent) {
            throw new RuntimeException('Expected a moved occurrence.');
        }
        same('05-15 10:00', $moved->recurrenceId?->format('m-d H:i'));
        same('05-16 12:00', $moved->start->format('m-d H:i'));
        same('05-12 12:00', $moved->recurrence?->additionalDates[0]->end?->format('m-d H:i'));
        $period = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13T10:30:00Z'), new DateTimeImmutable('2026-05-13T11:00:00Z'))]);
        same([], $query->setFilters($period)->get());
        $http->done();
    },
    'Перенесённое вхождение отбирается по своим датам' => static function (): void {
        $ics = str_replace('END:VCALENDAR', "BEGIN:VEVENT\r\nUID:test\r\nRECURRENCE-ID:20260514T080000Z\r\n"
            . "DTSTART:20260514T080000Z\r\nDURATION:PT4H\r\nSUMMARY:Override\r\nEND:VEVENT\r\nEND:VCALENDAR",
            eventIcs('Series', '20260513T080000Z', '20260513T090000Z', "RRULE:FREQ=DAILY;COUNT=3\r\n"));
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/recurring.ics', $ics)));
        $query = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        $period = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-14T10:00:00Z'), new DateTimeImmutable('2026-05-14T12:00:00Z'))]);
        $events = $query->setFilters($period)->get();
        same(['Override'], array_column($events, 'title'));
        same('12:00', $events[0]->end->format('H:i'));
        $http->done();
    },
];

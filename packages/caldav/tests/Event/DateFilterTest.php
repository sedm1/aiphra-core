<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\InvalidConfigurationException;
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Providers\CalDav\Provider;
use AiphraCore\Queries\DateRange;

return [
    /**
     * Для ИЛИ запрос получает общее окно. Для И достаточно узкого окна, а пересечение проверяется локально.
     */
    'Фильтры по датам учитывают И и ИЛИ' => static function (): void {
        $morning = eventEntry('/work/morning.ics', eventIcs('Morning', '20260513T080000Z', '20260513T090000Z'));
        $midday = eventEntry('/work/midday.ics', eventIcs('Midday'));
        $afternoon = eventEntry('/work/afternoon.ics', eventIcs('Afternoon', '20260513T140000Z', '20260513T150000Z'));
        $allDay = eventEntry('/work/spanning.ics', eventIcs('Spanning', '20260513T080000Z', '20260513T150000Z'));
        $http = (new FakeHttp())
            ->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body) use ($morning, $midday, $afternoon): Response {
                same(true, str_contains($body, 'start="20260513T080000Z" end="20260513T150000Z"'));

                return multi($morning . $midday . $afternoon);
            })
            ->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body) use ($morning, $midday, $afternoon): Response {
                same(false, str_contains($body, 'time-range'));
                same(false, str_contains($body, 'prop-filter'));

                return multi($morning . $midday . $afternoon);
            })
            ->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body) use ($morning, $allDay): Response {
                same(true, str_contains($body, 'start="20260513T080000Z" end="20260513T090000Z"'));

                return multi($morning . $allDay);
            });

        $query = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        $early = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13T08:00:00Z'), new DateTimeImmutable('2026-05-13T09:00:00Z'))]);
        $late = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13T14:00:00Z'), new DateTimeImmutable('2026-05-13T15:00:00Z'))]);
        same(['Morning', 'Afternoon'], array_column($query->setFilters([[$early, $late]])->get(), 'title'));
        same(['Morning', 'Afternoon'], array_column($query->setFilters([[$early, new Filter(EventField::Title, Operator::Equals, ['Afternoon'])]])->get(), 'title'));
        same(['Spanning'], array_column($query->setFilters([$early, $late])->get(), 'title'));
        $http->done();
    },
    /**
     * Проверить далёкие друг от друга окна ИЛИ и выбор узкого окна при И.
     */
    'Повторы раскрываются в выбранных окнах' => static function (): void {
        $event = eventEntry('/work/hours.ics', eventIcs('Every hour', '20260513T080000Z', '20260513T081000Z', "RRULE:FREQ=HOURLY;COUNT=5000\r\n"));
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi($event))
            ->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body) use ($event): Response {
                same(true, str_contains($body, 'start="20260513T080000Z" end="20260513T090000Z"'));

                return multi($event);
            });
        $query = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        $early = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-05-13T08:00:00Z'), new DateTimeImmutable('2026-05-13T09:00:00Z'))]);
        $far = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2027-05-13T08:00:00Z'), new DateTimeImmutable('2027-05-13T09:00:00Z'))]);
        $wide = new Filter(EventField::CustomDate, Operator::Between, [new DateRange(new DateTimeImmutable('2026-01-01Z'), new DateTimeImmutable('2026-06-01Z'))]);
        same(['Every hour'], array_column($query->setFilters([[$far, $early]])->limit(1)->get(), 'title'));
        same(['Every hour'], array_column($query->setFilters([$wide, $early])->get(), 'title'));
        $http->done();
    },
    /**
     * Проверить смену пояса у готового запроса, включая вхождения на весь день и сброс настройки.
     */
    'Смена пояса сохраняет моменты и даты на весь день' => static function (): void {
        $yesterday = str_replace(['DTSTART:20260513T100000Z', "DTEND:20260513T110000Z\r\n"],
            ['DTSTART;VALUE=DATE:20260512', ''], eventIcs('Yesterday'));
        $today = str_replace(['DATE:20260512', 'SUMMARY:Yesterday'], ['DATE:20260513', 'SUMMARY:Today'], $yesterday);
        $series = str_replace('END:VEVENT', "RRULE:FREQ=DAILY;COUNT=3\r\nEND:VEVENT", str_replace('SUMMARY:Yesterday', 'SUMMARY:Series', $yesterday));
        $timed = eventIcs('Timed', '20260512T220000Z', '20260512T223000Z');
        $seriesId = 'https://dav.test/work/series.ics';
        $http = (new FakeHttp())
            ->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body) use ($yesterday, $today, $series, $timed): Response {
                same(true, str_contains($body, 'start="20260512T210000Z" end="20260514T000000Z"'));

                return multi(eventEntry('/work/timed.ics', $timed) . eventEntry('/work/12.ics', $yesterday)
                    . eventEntry('/work/13.ics', $today) . eventEntry('/work/series.ics', $series));
            })
            ->expect('GET', $seriesId, new Response(200, $series))
            ->expect('GET', 'https://dav.test/work/timed.ics', new Response(200, $timed))
            ->expect('GET', 'https://dav.test/work/timed.ics', new Response(200, $timed));
        $provider = new Provider('https://dav.test/', $http);
        $calendar = $provider->calendar('/work/');
        $query = $calendar->events();
        same($provider, $provider->setTimezone('Europe/Moscow'));
        $from = new DateTimeImmutable('2026-05-13 00:00:00', new DateTimeZone('Europe/Moscow'));
        $events = $query->setFilters(new Filter(EventField::CustomDate, Operator::Between, [new DateRange($from, $from->modify('+2 hours'))]))->get();
        same(['Timed', 'Today', 'Series'], array_column($events, 'title'));
        [$timed, $today, $occurrence] = $events;
        same('2026-05-13 01:00 Europe/Moscow', $timed->start->format('Y-m-d H:i e'));
        same('2026-05-13 00:00 Europe/Moscow', $today->start->format('Y-m-d H:i e'));
        same('2026-05-14 00:00 Europe/Moscow', $today->end->format('Y-m-d H:i e'));
        same('2026-05-13 00:00 Europe/Moscow', $occurrence->start->format('Y-m-d H:i e'));
        same($occurrence->id, $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$occurrence->id]))->get()[0]->id);
        raises(InvalidConfigurationException::class, fn () => $provider->setTimezone('invalid-zone'));
        $timedQuery = $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$timed->id]));
        same('2026-05-13 01:30 Europe/Moscow', $timedQuery->get()[0]->end->format('Y-m-d H:i e'));
        same($provider, $provider->setTimezone(null));
        same('2026-05-12 22:30 UTC', $timedQuery->get()[0]->end->format('Y-m-d H:i e'));
        $http->done();
    },
];

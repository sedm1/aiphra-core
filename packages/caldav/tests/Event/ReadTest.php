<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\EventStatus;
use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\{AuthorizationException, ProviderResponseException, ValidationException};
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Providers\CalDav\Provider;
use AiphraCore\Queries\DateRange;

return [
    'Пагинация не скрывает ошибки ресурсов' => static function (): void {
        $valid = eventEntry('/work/meeting.ics', eventIcs('Meeting'));
        $denied = '<d:response><d:href>/work/denied.ics</d:href><d:status>HTTP/1.1 403 Forbidden</d:status></d:response>';
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi($valid . $denied));
        $events = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        raises(AuthorizationException::class, fn () => $events->limit(1)->get());
        $http->done();
    },
    'REPORT передаёт период UTC с исключённым концом' => static function (): void {
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body): Response {
            same('1', $headers['Depth']);
            same(true, str_contains($body, 'name="ATTENDEE"'));
            same(true, str_contains($body, '<c:prop-filter name="STATUS"><c:text-match>CONFIRMED</c:text-match>'));
            same(true, str_contains($body, '<c:prop-filter name="DESCRIPTION"><c:text-match>Agenda</c:text-match>'));
            same(true, str_contains($body, '<c:prop-filter name="LOCATION"><c:text-match>Room</c:text-match>'));
            same(true, str_contains($body, 'start="20260513T090000Z" end="20260513T120000Z"'));
            $details = "STATUS:CONFIRMED\r\nATTENDEE:mailto:person@example.test\r\nDESCRIPTION:Agenda\r\n";

            return multi(
                eventEntry('/work/without-status.ics', eventIcs('Без статуса', extra: "ATTENDEE:mailto:person@example.test\r\n"))
                . eventEntry('/work/broad-match.ics', eventIcs('Запасное', extra: $details . "LOCATION:Room 2\r\n"))
                . eventEntry('/work/meeting.ics', eventIcs('Планёрка', extra: $details . "LOCATION:Room\r\n")),
            );
        });
        $events = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        $range = new DateRange(new DateTimeImmutable('2026-05-13T12:00:00+03:00'), new DateTimeImmutable('2026-05-13T15:00:00+03:00'));
        $matches = $events->setFilters([
            new Filter(EventField::CustomDate, Operator::Between, [$range]),
            new Filter(EventField::Status, Operator::Equals, [EventStatus::Confirmed]),
            new Filter(EventField::Description, Operator::Contains, ['Agenda']),
            new Filter(EventField::Location, Operator::Equals, ['Room']),
            new Filter(EventField::Attendees, Operator::Has, ['person@example.test']),
        ])->get();
        same(['https://dav.test/work/meeting.ics'], array_column($matches, 'id'));
        $http->done();
    },
    'Отклонённый сервером фильтр применяется локально' => static function (): void {
        $http = (new FakeHttp())
            ->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body): Response {
                same(true, str_contains($body, '<c:prop-filter name="SUMMARY"><c:text-match>&lt;match&gt;'));

                return new Response(403, '<d:error xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><c:supported-filter/></d:error>');
            })
            ->expect('REPORT', 'https://dav.test/work/', static function (array $headers, string $body): Response {
                same(false, str_contains($body, 'prop-filter'));

                return multi(
                    eventEntry('/work/other.ics', eventIcs('Other')) . eventEntry('/work/match.ics', eventIcs('<match>')),
                );
            });
        $query = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        same(['<match>'], array_column($query->setFilters(new Filter(EventField::Title, Operator::Equals, ['<match>']))->get(), 'title'));
        $http->done();
    },
    'У событий всегда есть текст и обе даты' => static function (): void {
        $minimal = str_replace(["DTEND:20260513T110000Z\r\n", "SUMMARY:Removed\r\n"], '', eventIcs('Removed'));
        $duration = str_replace('DTEND:20260513T110000Z', 'DURATION:PT90M',
            eventIcs('Timed', extra: "DESCRIPTION:Details\r\nSTATUS:tentative\r\n"));
        $allDay = str_replace(['DTSTART:20260513T100000Z', "DTEND:20260513T110000Z\r\n"],
            ['DTSTART;VALUE=DATE:20260513', ''], eventIcs('All day'));
        $response = multi(
            eventEntry('/work/minimal.ics', $minimal) . eventEntry('/work/duration.ics', $duration) . eventEntry('/work/all-day.ics', $allDay),
        );
        $http = (new FakeHttp())
            ->expect('REPORT', 'https://dav.test/work/', $response)
            ->expect('REPORT', 'https://dav.test/work/', $response)
            ->expect('REPORT', 'https://dav.test/work/', $response);
        $events = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        [$minimal, $timed, $allDay] = $events->get();
        same('', $minimal->title);
        same('', $minimal->description);
        same(null, $minimal->status);
        same(DateTimeImmutable::class, $minimal->start::class);
        same(DateTimeImmutable::class, $minimal->end::class);
        same($minimal->start->getTimestamp(), $minimal->end->getTimestamp());
        same('Details', $timed->description);
        same(EventStatus::Tentative, $timed->status);
        same('11:30', $timed->end->format('H:i'));
        same(true, $allDay->allDay);
        same('2026-05-14 00:00', $allDay->end->format('Y-m-d H:i'));
        $allDayEvents = $events->setFilters(new Filter(EventField::CustomAllDay, Operator::Equals, [true]))->get();
        $timedEvents = $events->setFilters(new Filter(EventField::CustomAllDay, Operator::Equals, [false]))->get();
        same([$allDay->id], array_column($allDayEvents, 'id'));
        same([$minimal->id, $timed->id], array_column($timedEvents, 'id'));
        $http->done();
    },
    'Неверные поля события дают ошибку провайдера' => static function (): void {
        $summary = str_replace('SUMMARY:Broken', "BEGIN:SUMMARY\r\nEND:SUMMARY", eventIcs('Broken'));
        $end = str_replace('DTEND:20260513T110000Z', 'DTEND;VALUE=TEXT:invalid', eventIcs('Broken'));
        $http = (new FakeHttp())
            ->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/summary.ics', $summary)))
            ->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/end.ics', $end)));
        $events = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        raises(ProviderResponseException::class, fn () => $events->get());
        raises(ProviderResponseException::class, fn () => $events->get());
        $http->done();
    },
    'GET и REPORT отклоняют неверное начало серии' => static function (): void {
        $id = 'https://dav.test/work/bad.ics';
        $invalid = eventIcs('Invalid', '20260230T100000Z', '20260303T120000Z', "RRULE:FREQ=DAILY;COUNT=2\r\n");
        $http = (new FakeHttp())
            ->expect('GET', $id, new Response(200, $invalid))
            ->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/bad.ics', $invalid)));
        $events = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        $period = new DateRange(new DateTimeImmutable('2026-03-02'), new DateTimeImmutable('2026-03-04'));
        raises(ProviderResponseException::class, fn () => $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$id]))->get());
        raises(ProviderResponseException::class, fn () => $events->setFilters(new Filter(EventField::CustomDate, Operator::Between, [$period]))->get());
        $http->done();
    },
    'Чтение события отклоняет пути за пределами календаря' => static function (): void {
        $http = new FakeHttp();
        $events = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        foreach (['/elsewhere/e.ics', '/work/%2e%2e'] as $id) {
            raises(ValidationException::class, fn () => $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$id]))->get());
        }
        $http->done();
    },
    'После отказа multiget ресурсы читаются через GET' => static function (): void {
        $first = 'https://dav.test/work/first.ics';
        $second = 'https://dav.test/work/second.ics';
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', new Response(405))
            ->expect('GET', $first, new Response(200, eventIcs('First')))
            ->expect('GET', $second, new Response(200, eventIcs('Second')))
            ->expect('GET', $first, new Response(404))
            ->expect('GET', $first, new Response(403));
        $events = (new Provider('https://dav.test/', $http))->calendar('/work/')->events();
        same([], $events->setFilters(new Filter(EventField::Id, Operator::In, []))->get());
        same(['First', 'Second'], array_column($events->setFilters(new Filter(EventField::Id, Operator::In, [$first, $second]))->get(), 'title'));
        $single = $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$first]));
        same([], $single->get());
        raises(AuthorizationException::class, fn () => $single->get());
        $http->done();
    },
];

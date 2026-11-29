<?php

use AiphraCore\CalDav\Client;
use AiphraCore\CalDav\Event\EditableEventQuery;
use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\{ProviderResponseException, ValidationException};
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Queries\Selection;

return [
    /**
     * Событие меняется между REPORT и GET. Устаревшее совпадение исключает PUT.
     */
    'Без ETag из REPORT фильтр проверяется повторно' => static function (): void {
        $id = 'https://dav.test/work/e.ics';
        $http = (new FakeHttp())->expect('REPORT', 'https://dav.test/work/', multi(eventEntry('/work/e.ics', eventIcs('Previous'))))
            ->expect('GET', $id, new Response(200, eventIcs('Changed elsewhere'), ['etag' => '"v2"']));
        $events = new EditableEventQuery(new Client($http, 'https://dav.test/'), '/work/');
        $result = $events->setFilters(new Filter(EventField::Title, Operator::Equals, ['Previous']))->set([[EventField::Location, 'Room']])->edit();
        same([], $result->succeeded);
        same(412, $result->failed[$id]->getCode());
        $http->done();
    },
    'Изменение конца сохраняет часовой пояс серии' => static function (): void {
        $original = str_replace(
            ['DTSTART:20260513T100000Z', 'DTEND:20260513T110000Z'],
            ['DTSTART;TZID=America/New_York:20260513T090000', 'DTEND;TZID=America/New_York:20260513T100000'],
            eventIcs('Weekly', extra: "RRULE:FREQ=WEEKLY\r\n"),
        );
        $http = (new FakeHttp())
            ->expect('GET', 'https://dav.test/work/e.ics', new Response(200, $original, ['etag' => '"v1"']))
            ->expect('PUT', 'https://dav.test/work/e.ics', static function (array $headers, string $body): Response {
                same(true, str_contains($body, 'DTSTART;TZID=America/New_York:20260513T090000'));
                same(true, str_contains($body, 'DTEND;TZID=America/New_York:20260513T103000'));
                same(true, str_contains($body, 'RRULE:FREQ=WEEKLY'));

                return new Response(204);
            });
        $id = 'https://dav.test/work/e.ics';
        $events = new EditableEventQuery(new Client($http, 'https://dav.test/'), '/work/');
        $event = $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$id]))
            ->set([[EventField::End, new DateTimeImmutable('2026-05-13T14:30:00Z')]])->edit()->succeeded[$id];
        same('10:30 America/New_York', $event->end->format('H:i e'));
        $http->done();
    },
    'Редактирование сохраняет прочие поля' => static function (): void {
        $id = 'https://dav.test/work/e.ics';
        $http = (new FakeHttp())
            ->expect('GET', $id, new Response(200, eventIcs(
                'Old', extra: "X-EXAMPLE:keep\r\nDESCRIPTION:Keep description\r\nLOCATION:Office\r\n",
            ), ['etag' => '"v1"']))
            ->expect('PUT', $id, static function (array $headers, string $body): Response {
                same('"v1"', $headers['If-Match']);
                same(true, str_contains($body, 'X-EXAMPLE:keep'));
                same(true, str_contains($body, 'SUMMARY:New'));
                same(true, str_contains($body, 'DESCRIPTION:Keep description'));
                same(true, str_contains($body, "LOCATION:\r\n"));
                same(true, str_contains($body, 'DTSTART:20260513T100000Z'));
                same(true, str_contains($body, 'DTEND:20260513T110000Z'));

                return new Response(204);
            });
        $events = new EditableEventQuery(new Client($http, 'https://dav.test/'), '/work/');
        $selected = $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$id]));
        same('New', $selected->set([[EventField::Title, 'New'], [EventField::Location, '']])->edit()->succeeded[$id]->title);
        $http->done();
    },
    'Ошибки полей видны до чтения событий' => static function (): void {
        $id = 'https://dav.test/work/e.ics';
        $http = new FakeHttp();
        $events = new EditableEventQuery(new Client($http, 'https://dav.test/'), '/work/');
        $selected = $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$id]));
        raises(ValidationException::class, fn () => $selected->set(['title' => ''])->edit());
        raises(ValidationException::class, fn () => $selected->set([[EventField::Title, 123]])->edit());
        raises(ValidationException::class, fn () => $selected->set([[EventField::Start, '2026-05-13']])->edit());
        raises(ValidationException::class, fn () => $selected->set([[EventField::CustomAllDay, true]])->edit());
        $http->done();
    },
    'Удаление события требует сильного ETag' => static function (): void {
        $id = 'https://dav.test/work/e.ics';
        $http = (new FakeHttp())->expect('GET', $id, new Response(200, eventIcs('Meeting')));
        $driver = new Client($http, 'https://dav.test/');
        $selection = new Selection([[new Filter(EventField::Id, Operator::Equals, [$id])]]);
        same(true, $driver->deleteEvents('/work/', $selection)->failed[$id] instanceof ProviderResponseException);
        $http->done();
    },
    'Перенос начала сохраняет рассчитанный конец' => static function (): void {
        $original = str_replace('DTEND:20260513T110000Z', 'DURATION:PT1H', eventIcs('Meeting'));
        $http = (new FakeHttp())
            ->expect('GET', 'https://dav.test/work/e.ics', new Response(200, $original, ['etag' => '"v1"']))
            ->expect('PUT', 'https://dav.test/work/e.ics', static function (array $headers, string $body): Response {
                same('"v1"', $headers['If-Match']);
                same(true, str_contains($body, 'DTSTART:20260513T103000Z'));
                same(true, str_contains($body, 'DTEND:20260513T110000Z'));
                same(false, str_contains($body, 'DURATION:'));

                return new Response(204);
            });
        $id = 'https://dav.test/work/e.ics';
        $events = new EditableEventQuery(new Client($http, 'https://dav.test/'), '/work/');
        $event = $events->setFilters(new Filter(EventField::Id, Operator::Equals, [$id]))
            ->set([[EventField::Start, new DateTimeImmutable('2026-05-13T10:30:00Z')]])->edit()->succeeded[$id];
        same('11:00', $event->end->format('H:i'));
        $http->done();
    },
    'Правка неоднозначного времени сохраняет момент' => static function (): void {
        $original = str_replace(['DTSTART:20260513T100000Z', 'DTEND:20260513T110000Z'], [
            'DTSTART;TZID=Europe/Berlin:20261025T023000', 'DTEND;TZID=Europe/Berlin:20261025T040000',
        ], eventIcs('Time change'));
        $http = (new FakeHttp())
            ->expect('GET', 'https://dav.test/work/edit.ics', new Response(200, $original, ['etag' => '"v1"']))
            ->expect('PUT', 'https://dav.test/work/edit.ics', static function (array $headers, string $body): Response {
                same(true, str_contains($body, 'DTSTART:20261025T013000Z'));

                return new Response(204);
            });
        $query = new EditableEventQuery(new Client($http, 'https://dav.test/'), '/work/');
        $id = 'https://dav.test/work/edit.ics';
        $start = new DateTimeImmutable('2026-10-25T01:30:00Z');
        $result = $query->setFilters(new Filter(EventField::Id, Operator::Equals, [$id]))->set([[EventField::Start, $start]])->edit();
        same($start->getTimestamp(), $result->succeeded[$id]->start->getTimestamp());
        $http->done();
    },
];

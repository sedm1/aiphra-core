<?php

namespace AiphraCore\CalDav\Event;

use AiphraCore\CalDav\Calendar\CalendarCollection;
use AiphraCore\CalDav\Event\ICalendar\EventResource;
use AiphraCore\CalDav\WebDav\Connection;
use AiphraCore\Exceptions\{AiphraCoreException, ProviderException, ProviderResponseException, UnsupportedOperationException, ValidationException};
use AiphraCore\Http\{Errors, Response};
use AiphraCore\Objects\Events\{Event, EventMutationResult};
use AiphraCore\Queries\Selection;
use Closure;
use DateTimeImmutable;

/**
 * Запись событий через CalDAV.
 *
 * @internal
 */
final readonly class EventWriter {
    /**
     * Подключить чтение выборки с версиями ресурсов.
     */
    public function __construct(
        private Connection $connection,
        private CalendarCollection $calendars,
        private EventReader $events,
        private bool $conditionalCreate,
    ) {}

    /**
     * Создать ресурс с учётом URL из ответа сервера.
     */
    public function create(
        string $calendarId,
        ?EventTimezone $timezone,
        string $title,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        ?string $description,
        ?string $location,
        bool $allDay,
    ): Event {
        if ($title === '') {
            throw new ValidationException('Event title cannot be empty.');
        }

        $uid = bin2hex(random_bytes(16));
        $calendar = $this->calendars->url($calendarId);
        $url = $this->connection->urls->resolveChild($calendar, $uid . '.ics');
        $resource = EventResource::create($uid, $title, $start, $end, $description, $location, $allDay, $timezone);
        $headers = $this->conditionalCreate ? ['If-None-Match' => '*'] : [];
        $response = $this->put($url, $resource, $headers);
        if (isset($response->headers['location'])) {
            $url = $this->connection->urls->resolveChild($calendar, $response->headers['location']);
        }

        return $resource->get($url, $url);
    }

    /**
     * Изменить события. Без изменений вернуть текущие данные.
     */
    public function update(
        string $calendarId,
        Selection $selection,
        ?EventTimezone $timezone,
        ?string $title,
        ?DateTimeImmutable $start,
        ?DateTimeImmutable $end,
        ?string $description,
        ?string $location,
    ): EventMutationResult {
        if ($title === '') {
            throw new ValidationException('Event title cannot be empty.');
        }
        $change = null;
        if ($title !== null || $start !== null || $end !== null || $description !== null || $location !== null) {
            $change = function (EventSnapshot $snapshot, string $etag) use ($title, $start, $end, $description, $location): Event {
                $snapshot->resource->update($title, $start, $end, $description, $location);
                $event = $snapshot->resource->get($snapshot->url, $snapshot->url);
                $this->put($snapshot->url, $snapshot->resource, ['If-Match' => $etag]);

                return $event;
            };
        }

        return $this->mutate($calendarId, $selection, $timezone, $change);
    }

    /**
     * Отправить условный DELETE для каждого ресурса выборки.
     */
    public function delete(string $calendarId, Selection $selection, ?EventTimezone $timezone): EventMutationResult {
        return $this->mutate($calendarId, $selection, $timezone, function (EventSnapshot $snapshot, string $etag, Event $event): Event {
            Errors::check($this->connection->request('DELETE', $snapshot->url, ['If-Match' => $etag]));

            return $event;
        });
    }

    /**
     * Проверить выборку до записи и собрать результаты по ID.
     *
     * @param (Closure(EventSnapshot, string, Event): Event)|null $change
     */
    private function mutate(string $calendarId, Selection $selection, ?EventTimezone $timezone, ?Closure $change): EventMutationResult {
        if ($selection->limit === 0) {
            return new EventMutationResult();
        }

        $failed = [];
        $succeeded = [];
        $candidates = $this->readCandidates($calendarId, $selection, $timezone, $failed);
        // Проверить все фильтры до первой записи.
        $selected = iterator_to_array($selection->select($candidates, static fn (array $candidate): Event => $candidate[0]), false);
        foreach ($selected as [$event, $snapshot]) {
            $id = $event->id;
            if (isset($succeeded[$id]) || isset($failed[$id])) {
                continue;
            }
            try {
                $succeeded[$id] = $change === null ? $event : $this->write($event, $snapshot, $selection, $timezone, $change);
            } catch (AiphraCoreException $error) {
                $failed[$id] = $error;
            }
        }

        return new EventMutationResult($succeeded, $failed);
    }

    /**
     * Прочитать снимки с ETag и собрать ошибки чтения.
     *
     * @param array<string, AiphraCoreException> $failed
     * @return iterable<array{Event, EventSnapshot}>
     */
    private function readCandidates(string $calendarId, Selection $selection, ?EventTimezone $timezone, array &$failed): iterable {
        foreach ($this->events->candidates($calendarId, $selection, $timezone, withEtag: true) as $id => $candidate) {
            if ($candidate instanceof AiphraCoreException) {
                $failed[$id] = $candidate;
            } else {
                yield $candidate;
            }
        }
    }

    /**
     * Проверить версию ресурса и применить операцию с If-Match.
     *
     * @param Closure(EventSnapshot, string, Event): Event $change
     */
    private function write(Event $event, EventSnapshot $snapshot, Selection $selection, ?EventTimezone $timezone, Closure $change): Event {
        if (EventResource::resourceId($event->id) !== $event->id) {
            // Запись по URL вхождения затронула бы всю серию.
            throw new UnsupportedOperationException('Update or delete the recurring series by its series ID.');
        }
        $etag = self::strongEtag($snapshot->etag);
        if ($etag === null && $snapshot->fromReport) {
            // После GET перепроверить фильтры по свежей версии.
            $snapshot = $this->events->read($snapshot->url, $timezone);
            $event = $snapshot->resource->get($snapshot->url, $event->id);
            if (!$selection->matches($event)) {
                throw new ProviderException('The event no longer matches the selection.', 412);
            }
            $etag = self::strongEtag($snapshot->etag);
        }
        if ($etag === null) {
            throw new ProviderResponseException('CalDAV must provide a strong ETag to update or delete an event.');
        }

        return $change($snapshot, $etag, $event);
    }

    /**
     * Записать полный iCalendar-документ с заданными условиями HTTP.
     *
     * @param array<string, string> $headers
     */
    private function put(string $url, EventResource $resource, array $headers): Response {
        $response = $this->connection->request('PUT', $url, $headers + [
            'Content-Type' => 'text/calendar; charset=utf-8',
        ], $resource->serialize());
        Errors::check($response);

        return $response;
    }

    /**
     * Вернуть ETag, если он подходит для If-Match.
     */
    private static function strongEtag(?string $etag): ?string {
        return $etag !== null && preg_match('/^"[^"\r\n]*"$/D', $etag) === 1 ? $etag : null;
    }
}

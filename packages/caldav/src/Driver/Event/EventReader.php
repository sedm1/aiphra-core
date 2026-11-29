<?php

namespace AiphraCore\CalDav\Event;

use AiphraCore\CalDav\Calendar\CalendarCollection;
use AiphraCore\CalDav\Event\ICalendar\EventResource;
use AiphraCore\CalDav\WebDav\{Connection, Resource, ResponseParser, UrlResolver};
use AiphraCore\Exceptions\{AiphraCoreException, ProviderResponseException};
use AiphraCore\Http\{Errors, Response};
use AiphraCore\Objects\Events\Event;
use AiphraCore\Queries\{DateRange, Selection};

/**
 * Чтение событий через GET, calendar-multiget и calendar-query.
 *
 * @internal
 */
final readonly class EventReader {
    private const NS = 'urn:ietf:params:xml:ns:caldav';

    /**
     * Подключить транспорт и адреса календарей.
     */
    public function __construct(private Connection $connection, private CalendarCollection $calendars) {}

    /**
     * Прочитать кандидатов. Ошибки чтения по ID вернуть отдельно.
     *
     * @return iterable<string, array{Event, EventSnapshot}|AiphraCoreException>
     */
    public function candidates(string $calendarId, Selection $selection, ?EventTimezone $timezone, bool $withEtag = false): iterable {
        $calendar = $this->calendars->url($calendarId);
        $ids = $selection->candidateIds();
        if ($ids !== null) {
            yield from $this->byId($calendar, $ids, $timezone);

            return;
        }

        $windows = $selection->candidateWindows();
        // Отправить общее окно. Раскрыть повторы в исходных интервалах.
        $range = DateRange::cover($windows);
        if ($range !== null && $timezone !== null) {
            $range = $timezone->reportRange($range);
        }

        $filter = EventReportXml::propertyFilters($selection);
        $response = $this->query($calendar, $range, $filter, $withEtag);
        if ($filter !== '' && $response->status === 403
            && ResponseParser::hasError($response->body, self::NS, 'supported-filter', 'supported-collation')) {
            // Отказ сервера от фильтров свойств. Оставить фильтр по времени.
            $response = $this->query($calendar, $range, '', $withEtag);
        }

        foreach (ResponseParser::parse($response) as $resource) {
            $url = $this->connection->urls->resolveChild($calendar, $resource->url);
            $snapshot = $this->fromReport($url, $resource, $timezone)
                ?? throw new ProviderResponseException('CalDAV REPORT omitted event calendar-data.');
            foreach ($snapshot->resource->eventsInWindows($url, $windows) as $event) {
                yield $event->id => [$event, $snapshot];
            }
        }
    }

    /**
     * Прочитать полный iCalendar-ресурс и его ETag.
     */
    public function read(string $url, ?EventTimezone $timezone): EventSnapshot {
        $response = $this->connection->request('GET', $url, ['Accept' => 'text/calendar']);
        Errors::check($response);

        return new EventSnapshot($url, EventResource::parse($response->body, $timezone), $response->headers['etag'] ?? null);
    }

    /**
     * Прочитать события по ID с одним снимком на серию.
     *
     * @param list<string> $ids
     * @return iterable<string, array{Event, EventSnapshot}|AiphraCoreException>
     */
    private function byId(string $calendar, array $ids, ?EventTimezone $timezone): iterable {
        $keys = [];
        $requested = [];
        foreach ($ids as $id) {
            try {
                $url = $this->connection->urls->resolveChild($calendar, EventResource::resourceId($id));
                $key = UrlResolver::resourceKey($url);
                $keys[] = [$id, $key];
                $requested[$key] ??= $url;
            } catch (AiphraCoreException $error) {
                yield $id => $error;
            }
        }

        $loaded = count($requested) > 1 ? $this->multiget($calendar, $requested, $timezone) : [];
        foreach ($keys as [$id, $key]) {
            try {
                // Дочитать через GET ресурсы, пропущенные в multiget.
                $snapshot = $loaded[$key] ??= $this->read($requested[$key], $timezone);
                if ($snapshot instanceof AiphraCoreException) {
                    throw $snapshot;
                }
                yield $id => [$snapshot->resource->get($snapshot->url, $id), $snapshot];
            } catch (AiphraCoreException $error) {
                $loaded[$key] ??= $error;
                yield $id => $error;
            }
        }
    }

    /**
     * Прочитать ресурсы одним REPORT и сопоставить по URL.
     *
     * @param array<string, string> $requested
     * @return array<string, EventSnapshot|AiphraCoreException>
     */
    private function multiget(string $calendar, array $requested, ?EventTimezone $timezone): array {
        $response = $this->connection->request('REPORT', $calendar, [
            'Content-Type' => 'application/xml; charset=utf-8',
        ], EventReportXml::multiget($requested));

        if (in_array($response->status, [400, 403, 405, 413, 501], true)) {
            // Вернуть пустой ответ для повторного чтения через GET.
            return [];
        }

        $loaded = [];
        foreach (ResponseParser::parse($response, allowResourceErrors: true) as $resource) {
            $url = $this->connection->urls->resolveChild($calendar, $resource->url);
            $key = UrlResolver::resourceKey($url);
            if (!isset($requested[$key])) {
                continue;
            }
            try {
                $result = $resource->error ?? $this->fromReport($requested[$key], $resource, $timezone);
                if ($result !== null) {
                    $loaded[$key] = $result;
                }
            } catch (AiphraCoreException $error) {
                $loaded[$key] = $error;
            }
        }

        return $loaded;
    }

    /**
     * Отправить calendar-query с периодом и фильтрами свойств.
     */
    private function query(string $calendar, ?DateRange $range, string $filter, bool $withEtag): Response {
        return $this->connection->request('REPORT', $calendar, [
            'Depth' => '1',
            'Content-Type' => 'application/xml; charset=utf-8',
        ], EventReportXml::query($range, $filter, $withEtag));
    }

    /**
     * Извлечь снимок из REPORT или вернуть null без calendar-data.
     */
    private function fromReport(string $url, Resource $resource, ?EventTimezone $timezone): ?EventSnapshot {
        $data = $resource->text(self::NS, 'calendar-data');

        return $data === '' ? null
            : new EventSnapshot($url, EventResource::parse($data, $timezone), trim($resource->text('DAV:', 'getetag')), fromReport: true);
    }
}

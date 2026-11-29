<?php

namespace AiphraCore\CalDav\Event;

use AiphraCore\CalDav\Event\ICalendar\EventResource;

/**
 * Снимок iCalendar с URL, ETag и способом чтения.
 *
 * @internal
 */
final readonly class EventSnapshot {
    /**
     * Связать документ с ETag и отметить, получен ли он из REPORT.
     */
    public function __construct(
        public string $url,
        public EventResource $resource,
        public ?string $etag = null,
        public bool $fromReport = false,
    ) {}
}

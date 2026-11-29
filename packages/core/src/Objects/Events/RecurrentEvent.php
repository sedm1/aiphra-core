<?php

namespace AiphraCore\Objects\Events;

use AiphraCore\Enums\EventStatus;
use DateTimeImmutable;

/**
 * Серия или её вхождение со сведениями о повторах.
 */
final readonly class RecurrentEvent extends Event {
    /**
     * Связать событие с серией. В recurrenceId хранить исходное начало вхождения.
     *
     * @param list<string>|null $attendees
     * @param list<string> $knownAbsentFields
     */
    public function __construct(
        string $id,
        string $title,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        public string $seriesId,
        public ?Recurrence $recurrence,
        public ?DateTimeImmutable $recurrenceId = null,
        bool $allDay = false,
        ?EventStatus $status = null,
        ?array $attendees = null,
        string $description = '',
        ?string $location = null,
        mixed $nativeData = null,
        array $knownAbsentFields = [],
    ) {
        parent::__construct($id, $title, $start, $end, $allDay, $status, $attendees, $description, $location, $nativeData, $knownAbsentFields);
    }
}

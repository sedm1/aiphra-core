<?php

namespace AiphraCore\Objects\Events;

use AiphraCore\Enums\EventStatus;
use AiphraCore\Exceptions\ValidationException;
use DateTimeImmutable;

/**
 * Событие с началом и концом в DateTimeImmutable.
 */
readonly class Event {
    /**
     * Собрать событие и проверить порядок его дат.
     *
     * @param list<string>|null $attendees [] означает отсутствие участников, null — отсутствие данных.
     * @param list<string> $knownAbsentFields Поля, отсутствие которых подтвердил источник.
     */
    public function __construct(
        public string $id,
        public string $title,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public bool $allDay = false,
        public ?EventStatus $status = null,
        public ?array $attendees = null,
        public string $description = '',
        public ?string $location = null,
        private mixed $nativeData = null,
        private array $knownAbsentFields = [],
    ) {
        if ($end < $start) {
            throw new ValidationException('An event cannot end before it starts.');
        }
    }

    /**
     * Проверить, подтвердил ли источник отсутствие поля.
     *
     * @internal
     */
    public function isKnownAbsent(string $field): bool {
        return in_array($field, $this->knownAbsentFields, true);
    }

    /**
     * Вернуть исходные данные события, сохранённые драйвером.
     */
    public function native(): mixed {
        return $this->nativeData;
    }
}

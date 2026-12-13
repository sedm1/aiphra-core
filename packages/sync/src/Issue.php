<?php

namespace AiphraCore\Sync;

use Exception;

/**
 * Причина, участник и при наличии исходная ошибка провайдера.
 */
final readonly class Issue {
    /**
     * Связать проблему с конкретной записью или операцией плана.
     */
    public function __construct(
        public Problem $problem,
        public ?string $calendar = null,
        public ?string $eventId = null,
        public ?int $operation = null,
        public ?Exception $error = null,
    ) {}
}

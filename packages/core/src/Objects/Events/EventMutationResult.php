<?php

namespace AiphraCore\Objects\Events;

use AiphraCore\Exceptions\AiphraCoreException;

/**
 * Результат записи с успешными событиями и сбоями по ID.
 */
final readonly class EventMutationResult {
    /**
     * Сохранить результат каждой операции по ID события.
     *
     * @param array<string, Event> $succeeded
     * @param array<string, AiphraCoreException> $failed
     */
    public function __construct(public array $succeeded = [], public array $failed = []) {}
}

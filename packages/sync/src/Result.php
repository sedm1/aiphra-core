<?php

namespace AiphraCore\Sync;

use AiphraCore\Objects\Events\Event;

/**
 * Подтверждённые операции и причина остановки. Индексы соответствуют Plan::operations.
 */
final readonly class Result {
    /**
     * Сохранить подтверждения провайдера и число операций, до которых выполнение не дошло.
     *
     * @param array<int, Event> $succeeded
     * @param list<Issue> $issues
     */
    public function __construct(public array $succeeded, public array $issues, public int $skipped) {}

    /**
     * Проверить завершение без ошибок.
     */
    public function successful(): bool {
        return $this->issues === [];
    }
}

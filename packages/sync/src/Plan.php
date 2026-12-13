<?php

namespace AiphraCore\Sync;

use Countable;

/**
 * Предварительный план. При наличии препятствий запрещено выполнять даже его доступную часть.
 */
final readonly class Plan implements Countable {
    /**
     * Сохранить операции в порядке исполнения.
     *
     * @param list<Operation> $operations
     * @param list<Issue> $issues
     * @internal
     */
    public function __construct(public array $operations, public array $issues) {}

    /**
     * Проверить готовность плана без подтверждения удаления.
     */
    public function canApply(): bool {
        return $this->issues === [];
    }

    /**
     * Подсчитать операции заданного вида или все изменения.
     */
    public function count(?Action $action = null): int {
        if ($action === null) {
            return count($this->operations);
        }

        return count(array_filter($this->operations, static fn (Operation $item): bool => $item->action === $action));
    }

    /**
     * Вернуть точный минимум только для выполнимой цели при независимой записи каждого ключа.
     */
    public function minimum(): ?int {
        return $this->canApply() ? count($this->operations) : null;
    }
}

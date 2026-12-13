<?php

namespace AiphraCore\Queries;

use AiphraCore\Objects\Events\{Event, EventData, EventMutationResult};

/**
 * Операции записи публичного запроса событий независимо от транспорта.
 */
interface EventMutations {
    /**
     * Проверить ограничения записи без изменения источника. Null в data означает удаление.
     */
    public function validateWrite(?Event $current, ?EventData $data): void;

    /**
     * Создать событие со значениями из set().
     */
    public function add(): Event;

    /**
     * Изменить события текущей выборки.
     */
    public function edit(): EventMutationResult;

    /**
     * Удалить события текущей выборки.
     */
    public function del(): EventMutationResult;
}

<?php

namespace AiphraCore\Sync;

/**
 * Одна операция над одним ресурсом календаря.
 */
enum Action: string {
    /**
     * Добавить отсутствующий ключ.
     */
    case Create = 'create';

    /**
     * Обновить поля существующей записи.
     */
    case Update = 'update';

    /**
     * Удалить лишнюю запись в режиме зеркала.
     */
    case Delete = 'delete';
}

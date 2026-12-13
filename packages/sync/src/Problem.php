<?php

namespace AiphraCore\Sync;

/**
 * Причина остановки синхронизации.
 */
enum Problem: string {
    /**
     * Не удалось получить полный снимок.
     */
    case ReadFailed = 'read_failed';

    /**
     * Два события одного календаря имеют общий ключ или ID.
     */
    case Duplicate = 'duplicate';

    /**
     * Запрос источника поддерживает только чтение.
     */
    case ReadOnly = 'read_only';

    /**
     * Права календаря запрещают операцию.
     */
    case Forbidden = 'forbidden';

    /**
     * Для строгой проверки не хватает сведений о правах.
     */
    case UnknownPermissions = 'unknown_permissions';

    /**
     * Запись приведёт к потере данных или нарушит ограничения источника.
     */
    case Unsupported = 'unsupported';

    /**
     * Потребитель не выбрал одну из разных версий.
     */
    case Conflict = 'conflict';

    /**
     * Данные изменились после расчёта или план уже использован.
     */
    case StalePlan = 'stale_plan';

    /**
     * Потребитель не подтвердил удаление.
     */
    case DeleteConfirmation = 'delete_confirmation';

    /**
     * Источник не подтвердил запись.
     */
    case WriteFailed = 'write_failed';
}

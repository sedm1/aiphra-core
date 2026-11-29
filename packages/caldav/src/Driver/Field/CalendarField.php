<?php

namespace AiphraCore\CalDav\Field;

/**
 * Поля календаря для запросов CalDAV.
 */
enum CalendarField: string {
    /**
     * Публичный ID.
     */
    case Id = 'id';

    /**
     * Отображаемое имя.
     */
    case Name = 'name';

    /**
     * Часовой пояс.
     */
    case Timezone = 'timezone';
}

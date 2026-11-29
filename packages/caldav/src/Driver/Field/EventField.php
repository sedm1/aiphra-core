<?php

namespace AiphraCore\CalDav\Field;

/**
 * Поля событий для фильтрации и чтения.
 *
 * Custom обозначает вычисляемые поля.
 */
enum EventField: string {

    /**
     * ID события.
     */
    case Id = 'id';

    /**
     * Заголовок.
     */
    case Title = 'title';

    /**
     * Описание.
     */
    case Description = 'description';

    /**
     * Начало.
     */
    case Start = 'start';

    /**
     * Конец.
     */
    case End = 'end';

    /**
     * Фильтр по периоду.
     */
    case CustomDate = 'date';

    /**
     * Признак события на весь день.
     */
    case CustomAllDay = 'allDay';

    /**
     * Место проведения.
     */
    case Location = 'location';

    /**
     * Список участников.
     */
    case Attendees = 'attendees';

    /**
     * Статус.
     */
    case Status = 'status';
}

<?php

namespace AiphraCore\Providers\GoogleCalendar;

use AiphraCore\CalDav\Field\CalendarField;
use AiphraCore\Exceptions\{UnsupportedOperationException, ValidationException};
use AiphraCore\Http\HttpClient;
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Providers\GoogleCalendar\Internal\CalendarWriter;
use AiphraCore\Queries\CalendarQuery;
use AiphraCore\Sources\Reader;

/**
 * Запрос списка и создания календарей Google.
 */
final class Calendars extends CalendarQuery {
    private readonly CalendarWriter $writer;

    /**
     * Подключить чтение и создание календарей.
     */
    public function __construct(Reader $reader, HttpClient $http) {
        parent::__construct($reader);
        $this->writer = new CalendarWriter($http);
    }

    /**
     * Создать календарь с именем и необязательным часовым поясом.
     */
    public function add(): Calendar {
        $selection = $this->selection();
        if ($selection->groups !== [] || $selection->limit !== null || $selection->offset !== 0) {
            throw new UnsupportedOperationException('Create a calendar from the unfiltered calendar resource.');
        }
        $name = $this->values[CalendarField::Name->value] ?? null;
        $timezone = $this->values[CalendarField::Timezone->value] ?? null;
        if (!is_string($name) || ($timezone !== null && !is_string($timezone))
            || array_diff_key($this->values, [CalendarField::Name->value => true, CalendarField::Timezone->value => true]) !== []) {
            throw new ValidationException('Creating a calendar requires a name and supports an optional timezone.');
        }

        return $this->writer->create($name, $timezone);
    }
}

<?php

namespace AiphraCore\CalDav\Event\ICalendar;

use AiphraCore\Exceptions\ProviderResponseException;
use AiphraCore\Enums\{RecurrenceFrequency, Weekday};
use AiphraCore\Objects\Events\{Recurrence, RecurrenceDate, RecurrenceDay};
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Sabre\VObject\Component\{VCalendar, VEvent};
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\Property\ICalendar\DateTime as ICalDateTime;
use Sabre\VObject\Property\ICalendar\{Period, Recur};

/**
 * Правило повторения из RRULE, RDATE и EXDATE.
 *
 * @internal
 */
final class RecurrenceParser {
    /**
     * Проиндексировать правила повторения основных компонентов по UID.
     *
     * @return array<string, Recurrence>
     */
    public static function forCalendar(VCalendar $document): array {
        $recurrences = [];
        foreach ($document->getBaseComponents('VEVENT') as $event) {
            if ($event instanceof VEvent && ($recurrence = self::forEvent($event)) !== null) {
                $uid = EventProperty::text($event->__get('UID')) ?? '';
                $recurrences[$uid] = $recurrence;
            }
        }

        return $recurrences;
    }

    /**
     * Прочитать правило VEVENT или унаследовать его у серии.
     */
    public static function forEvent(VEvent $event): ?Recurrence {
        if ($event->__isset('RECURRENCE-ID') || (!$event->__isset('RRULE') && !$event->__isset('RDATE'))) {
            return null;
        }

        try {
            [$start] = EventDates::read($event);

            return self::read($event, $start);
        } catch (Exception $error) {
            throw new ProviderResponseException('Invalid VEVENT recurrence.', previous: $error);
        }
    }

    /**
     * Прочитать повторы. Плавающие UNTIL и RDATE взять в поясе серии.
     */
    private static function read(VEvent $event, DateTimeImmutable $start): Recurrence {
        $timezone = $start->getTimezone();
        $rule = $event->__get('RRULE');
        $parts = $rule instanceof Recur ? $rule->getParts() : [];

        return new Recurrence(
            start: $start,
            frequency: $rule instanceof Recur ? self::frequency($parts['FREQ'] ?? null) : null,
            interval: isset($parts['INTERVAL']) ? self::number($parts['INTERVAL']) : null,
            count: isset($parts['COUNT']) ? self::number($parts['COUNT']) : null,
            until: isset($parts['UNTIL']) ? self::until($parts['UNTIL'], $timezone) : null,
            weekStart: isset($parts['WKST']) ? self::weekday($parts['WKST']) : null,
            byDay: array_map(self::day(...), self::values($parts['BYDAY'] ?? [])),
            bySecond: self::numbers($parts['BYSECOND'] ?? []),
            byMinute: self::numbers($parts['BYMINUTE'] ?? []),
            byHour: self::numbers($parts['BYHOUR'] ?? []),
            byMonthDay: self::numbers($parts['BYMONTHDAY'] ?? []),
            byYearDay: self::numbers($parts['BYYEARDAY'] ?? []),
            byWeekNumber: self::numbers($parts['BYWEEKNO'] ?? []),
            byMonth: self::numbers($parts['BYMONTH'] ?? []),
            bySetPosition: self::numbers($parts['BYSETPOS'] ?? []),
            additionalDates: self::additionalDates($event, $timezone),
            excludedDates: self::excludedDates($event),
        );
    }

    /**
     * Преобразовать FREQ в перечисление частот повторения.
     */
    private static function frequency(mixed $value): RecurrenceFrequency {
        return (is_string($value) ? RecurrenceFrequency::tryFrom($value) : null)
            ?? throw new ProviderResponseException('Invalid RRULE frequency.');
    }

    /**
     * Преобразовать двухбуквенный код дня недели в Weekday.
     */
    private static function weekday(mixed $value): Weekday {
        return (is_string($value) ? Weekday::tryFrom($value) : null)
            ?? throw new ProviderResponseException('Invalid RRULE weekday.');
    }

    /**
     * Прочитать день и номер. Например, -1FR означает последнюю пятницу.
     */
    private static function day(mixed $value): RecurrenceDay {
        if (!is_string($value) || !preg_match('/^([+-]?\d{1,2})?([A-Z]{2})$/D', $value, $parts)) {
            throw new ProviderResponseException('Invalid RRULE BYDAY value.');
        }

        return new RecurrenceDay(self::weekday($parts[2]), $parts[1] === '' ? null : (int) $parts[1]);
    }

    /**
     * Прочитать целое число из RRULE.
     */
    private static function number(mixed $value): int {
        if (!is_string($value) || !preg_match('/^[+-]?\d+$/D', $value)) {
            throw new ProviderResponseException('RRULE numeric values must be integers.');
        }

        return (int) $value;
    }

    /**
     * Нормализовать числовое ограничение RRULE в список целых.
     *
     * @return list<int>
     */
    private static function numbers(string|array $value): array {
        return array_map(self::number(...), self::values($value));
    }

    /**
     * Собрать список из одного или нескольких значений RRULE.
     *
     * @param string|list<string> $value
     * @return list<string>
     */
    private static function values(string|array $value): array {
        return is_array($value) ? $value : [$value];
    }

    /**
     * Прочитать UNTIL с поясом серии для плавающей даты.
     */
    private static function until(mixed $value, DateTimeZone $timezone): DateTimeImmutable {
        if (!is_string($value)) {
            throw new ProviderResponseException('RRULE UNTIL must be a date or date-time.');
        }

        return strlen($value) === 8 ? DateTimeParser::parseDate($value, $timezone) : DateTimeParser::parseDateTime($value, $timezone);
    }

    /**
     * Собрать RDATE. При одинаковом начале выбрать период с концом.
     *
     * @return list<RecurrenceDate>
     */
    private static function additionalDates(VEvent $event, DateTimeZone $timezone): array {
        $dates = [];
        foreach ($event->select('RDATE') as $property) {
            if ($property instanceof ICalDateTime) {
                foreach ($property->getDateTimes($timezone) as $date) {
                    if (!$date instanceof DateTimeImmutable) {
                        throw new ProviderResponseException('RDATE must contain a date or a period.');
                    }
                    $dates[$date->getTimestamp()] ??= new RecurrenceDate($date);
                }
            } elseif ($property instanceof Period) {
                foreach ($property->getParts() as $period) {
                    $date = self::period($period, $timezone);
                    $dates[$date->start->getTimestamp()] = $date;
                }
            }
        }
        ksort($dates);

        return array_values($dates);
    }

    /**
     * Прочитать RDATE с концом в виде даты или длительности.
     */
    private static function period(string $value, DateTimeZone $timezone): RecurrenceDate {
        [$from, $to] = array_pad(explode('/', $value, 2), 2, '');
        $start = DateTimeParser::parseDateTime($from, $timezone);
        $end = str_starts_with($to, 'P') || str_starts_with($to, '+P')
            ? $start->add(DateTimeParser::parseDuration($to))
            : DateTimeParser::parseDateTime($to, $timezone);

        return new RecurrenceDate($start, $end);
    }

    /**
     * Собрать уникальные даты EXDATE и отсортировать их по моменту начала.
     *
     * @return list<DateTimeImmutable>
     */
    private static function excludedDates(VEvent $event): array {
        $dates = [];
        $utc = new DateTimeZone('UTC');
        foreach ($event->select('EXDATE') as $property) {
            if (!$property instanceof ICalDateTime) {
                continue;
            }
            foreach ($property->getDateTimes($utc) as $date) {
                if ($date instanceof DateTimeImmutable) {
                    $dates[$date->getTimestamp()] = $date;
                }
            }
        }
        ksort($dates);

        return array_values($dates);
    }
}

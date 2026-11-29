<?php

namespace AiphraCore\CalDav\Event;

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\{EventStatus, Operator};
use AiphraCore\Queries\{DateRange, Selection};
use DateTimeZone;

/**
 * XML для calendar-query и calendar-multiget.
 *
 * @internal
 */
final class EventReportXml {
    private const NS = 'urn:ietf:params:xml:ns:caldav';
    private const TEXT_PROPERTIES = [
        EventField::Title->value => 'SUMMARY',
        EventField::Description->value => 'DESCRIPTION',
        EventField::Location->value => 'LOCATION',
    ];
    private const UTC_TIMEZONE = "<c:timezone>BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Aiphra//CalDAV//EN\r\n"
        . "BEGIN:VTIMEZONE\r\nTZID:UTC\r\nBEGIN:STANDARD\r\nDTSTART:19700101T000000\r\n"
        . "TZOFFSETFROM:+0000\r\nTZOFFSETTO:+0000\r\nEND:STANDARD\r\nEND:VTIMEZONE\r\nEND:VCALENDAR</c:timezone>";

    /**
     * Собрать calendar-query для VEVENT с ETag при записи.
     */
    public static function query(?DateRange $range, string $propertyFilters, bool $withEtag): string {
        $timeRange = $range === null ? '' : self::timeRange($range);
        $properties = $withEtag ? '<d:getetag/><c:calendar-data/>' : '<c:calendar-data/>';

        // Использовать UTC для плавающих дат, как при разборе iCalendar.
        $timezone = $range === null ? '' : self::UTC_TIMEZONE;

        return '<c:calendar-query xmlns:d="DAV:" xmlns:c="' . self::NS . '">'
            . '<d:prop>' . $properties . '</d:prop><c:filter><c:comp-filter name="VCALENDAR">'
            . '<c:comp-filter name="VEVENT">' . $timeRange . $propertyFilters . '</c:comp-filter>'
            . '</c:comp-filter></c:filter>' . $timezone . '</c:calendar-query>';
    }

    /**
     * Собрать calendar-multiget с путями запрошенных ресурсов.
     *
     * @param iterable<string> $urls
     */
    public static function multiget(iterable $urls): string {
        $hrefs = '';
        foreach ($urls as $url) {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            $query = parse_url($url, PHP_URL_QUERY);
            $href = $path . ($query === null ? '' : '?' . $query);
            $hrefs .= '<d:href>' . htmlspecialchars($href, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</d:href>';
        }

        return '<c:calendar-multiget xmlns:d="DAV:" xmlns:c="' . self::NS . '">'
            . '<d:prop><d:getetag/><c:calendar-data/></d:prop>' . $hrefs . '</c:calendar-multiget>';
    }

    /**
     * Собрать серверные фильтры без потери совпадений.
     */
    public static function propertyFilters(Selection $selection): string {
        $xml = '';
        foreach ($selection->groups as $group) {
            // CalDAV объединяет свойства через И. ИЛИ проверяет ядро.
            if (count($group) !== 1) {
                continue;
            }
            $filter = $group[0];
            $value = array_first($filter->value);
            $property = match ($filter->operator) {
                Operator::Equals => $filter->field === EventField::Status->value ? 'STATUS' : (self::TEXT_PROPERTIES[$filter->field] ?? null),
                Operator::Contains => self::TEXT_PROPERTIES[$filter->field] ?? null,
                Operator::Has => $filter->field === EventField::Attendees->value ? 'ATTENDEE' : null,
                default => null,
            };
            if ($property === 'STATUS') {
                $value = $value instanceof EventStatus ? $value->value : null;
            }
            if ($property === null || !is_string($value) || $value === ''
                || preg_match('/^[^\x00-\x1F\x{FFFE}\x{FFFF}]+$/uD', $value) !== 1) {
                continue;
            }

            // Для Equals сузить выборку поиском подстроки.
            $text = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<c:prop-filter name="' . $property . '"><c:text-match>' . $text . '</c:text-match></c:prop-filter>';
        }

        return $xml;
    }

    /**
     * Записать границы периода в UTC с точностью до секунды.
     */
    private static function timeRange(DateRange $range): string {
        $zone = new DateTimeZone('UTC');
        $from = $range->from->setTimezone($zone)->format('Ymd\THis\Z');
        $to = $range->to->setTimezone($zone);
        if ($to->format('u') !== '000000') {
            // Округлить исключительную границу вверх до секунды.
            $to = $to->modify('+1 second');
        }

        return '<c:time-range start="' . $from . '" end="' . $to->format('Ymd\THis\Z') . '"/>';
    }
}

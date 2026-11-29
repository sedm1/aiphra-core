<?php

namespace AiphraCore\CalDav\Event\ICalendar;

use AiphraCore\Exceptions\{ProviderResponseException, ValidationException};
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\Property\ICalendar\DateTime as ICalDateTime;

/**
 * Даты VEVENT с форматом и часовым поясом iCalendar.
 *
 * @internal
 */
final class EventDates {
    /**
     * Прочитать границы, вычислить неявный конец и распознать DATE.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable, bool}
     */
    public static function read(VEvent $event): array {
        $startProperty = $event->__get('DTSTART');
        $endProperty = $event->__get('DTEND');
        $timezone = new DateTimeZone('UTC');
        try {
            if (!$startProperty instanceof ICalDateTime || ($start = self::parse($startProperty, $timezone)) === null) {
                throw new ProviderResponseException('VEVENT is missing DTSTART.');
            }
            $allDay = !$startProperty->hasTime();
            if ($endProperty !== null) {
                if (!$endProperty instanceof ICalDateTime || ($end = self::parse($endProperty, $timezone)) === null) {
                    throw new ProviderResponseException('VEVENT has an invalid DTEND.');
                }
            } else {
                $duration = EventProperty::text($event->__get('DURATION'));
                $end = $duration !== null ? $start->add(DateTimeParser::parseDuration($duration))
                    : ($allDay ? $start->modify('+1 day') : $start);
            }
            if ($end < $start) {
                throw new ProviderResponseException('VEVENT ends before its start.');
            }

            return [$start, $end, $allDay];
        } catch (Exception $error) {
            throw new ProviderResponseException('Invalid VEVENT dates.', previous: $error);
        }
    }

    /**
     * Проверить границы перед записью. Для DATE требуются целые дни.
     */
    public static function validate(DateTimeImmutable $start, DateTimeImmutable $end, bool $allDay): void {
        if ($start >= $end) {
            throw new ValidationException('An event must end after its start.');
        }
        if ($start->format('u') !== '000000' || $end->format('u') !== '000000') {
            throw new ValidationException('CalDAV event times must use whole seconds.');
        }
        if ($allDay && ($start->format('H:i:s.u') !== '00:00:00.000000' || $end->format('H:i:s.u') !== '00:00:00.000000'
            || $start->format('Ymd') >= $end->format('Ymd'))) {
            throw new ValidationException('An all-day event requires whole calendar dates.');
        }
    }

    /**
     * Записать дату в прежнем формате и при необходимости сохранить пояс.
     */
    public static function write(VEvent $event, string $name, DateTimeImmutable $value, bool $allDay, bool $keepTimezone = false): void {
        $original = $event->__get($name) ?? $event->__get('DTSTART');
        $event->remove($name);
        if ($allDay) {
            $event->add($name, $value->format('Ymd'), ['VALUE' => 'DATE']);

            return;
        }
        $utc = new DateTimeZone('UTC');
        if ($original instanceof ICalDateTime) {
            $originalDate = $original->getDateTime($utc);
            $parameter = $original->parameters()['TZID'] ?? null;
            $tzid = $parameter?->getValue();
            if ($tzid !== null && $tzid !== '' && $originalDate !== null) {
                $local = $value->setTimezone($originalDate->getTimezone());
                $text = $local->format('Ymd\THis');
                if (!self::isLaterFold($local) && DateTimeParser::parseDateTime($text, $local->getTimezone()) == $local) {
                    $event->add($name, $text, ['TZID' => $tzid]);

                    return;
                }
                if ($keepTimezone) {
                    throw new ValidationException('The new date is ambiguous in the original time zone.');
                }
            }
        }
        $format = $original instanceof ICalDateTime && $original->isFloating() ? 'Ymd\THis' : 'Ymd\THis\Z';
        $event->add($name, $value->setTimezone($utc)->format($format));
    }

    /**
     * Разобрать дату Sabre и сверить её с исходным значением iCalendar.
     */
    private static function parse(ICalDateTime $property, DateTimeZone $timezone): ?DateTimeImmutable {
        $date = $property->getDateTime($timezone);
        if ($date === null) {
            return null;
        }

        // Проверить исходные дату и час, которые Sabre может нормализовать.
        $value = $property->getParts()[0];
        [$year, $month, $day] = sscanf($value, '%4d%2d%2d');
        if (!checkdate($month, $day, $year) || ($property->hasTime() && substr($value, 9, 2) > '23')) {
            throw new ProviderResponseException('VEVENT contains an invalid calendar date or time.');
        }

        return $date;
    }

    /**
     * Проверить, повторно ли наступило местное время после перевода часов.
     */
    private static function isLaterFold(DateTimeImmutable $date): bool {
        $time = $date->getTimestamp();
        $transitions = $date->getTimezone()->getTransitions($time - 86400, $time + 1);
        if (!$transitions || count($transitions) < 2) {
            return false;
        }
        $current = $transitions[count($transitions) - 1];
        $previous = $transitions[count($transitions) - 2];

        return $time - $current['ts'] < $previous['offset'] - $current['offset'];
    }
}

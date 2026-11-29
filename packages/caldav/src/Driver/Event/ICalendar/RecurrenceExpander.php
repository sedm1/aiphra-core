<?php

namespace AiphraCore\CalDav\Event\ICalendar;

use AiphraCore\Exceptions\ProviderResponseException;
use AiphraCore\Objects\Events\Recurrence;
use AiphraCore\Queries\DateRange;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Sabre\VObject\Component\{VCalendar, VEvent};
use Sabre\VObject\Property\ICalendar\DateTime as ICalDateTime;

/**
 * Вхождения серии iCalendar за период.
 *
 * @internal
 */
final class RecurrenceExpander {
    /**
     * Раскрыть повторы в копии документа Sabre.
     *
     * @param array<string, Recurrence> $recurrences
     */
    public static function expand(VCalendar $document, DateRange $range, array $recurrences): VCalendar {
        $calendar = clone $document;
        // Включить вхождения на левой границе для точной проверки.
        $window = new DateRange($range->from->sub(new DateInterval('PT1S')), $range->to);
        foreach ($calendar->select('VEVENT') as $event) {
            if (!$event instanceof VEvent) {
                continue;
            }
            [$start, $end, $allDay] = EventDates::read($event);
            if ($event->__isset('RECURRENCE-ID') && $event->__isset('DURATION') && !$event->__isset('DTEND')) {
                // Явный DTEND сохраняет длину исключения при раскрытии Sabre.
                EventDates::write($event, 'DTEND', $end, $allDay);
                $event->remove('DURATION');
            }
            if ($event->__isset('RDATE') && !$event->__isset('RECURRENCE-ID')) {
                self::includeExplicitDates($calendar, $event, $recurrences, $start, $end, $allDay, $window);
            }
        }

        return $calendar->expand($window->from, $window->to);
    }

    /**
     * Добавить RDATE с их длительностью, исключениями и заменами.
     *
     * @param array<string, Recurrence> $recurrences
     */
    private static function includeExplicitDates(
        VCalendar $calendar,
        VEvent $series,
        array $recurrences,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        bool $allDay,
        DateRange $window,
    ): void {
        $uid = EventProperty::text($series->__get('UID'));
        if ($uid === null || $uid === '') {
            throw new ProviderResponseException('A recurring VEVENT must have a UID.');
        }
        $recurrence = $recurrences[$uid] ?? throw new ProviderResponseException('Missing recurrence for VEVENT with RDATE.');
        $excluded = [];
        foreach ($recurrence->excludedDates as $date) {
            $excluded[$date->getTimestamp()] = true;
        }
        $utc = new DateTimeZone('UTC');
        foreach ($calendar->select('VEVENT') as $event) {
            if (!$event instanceof VEvent || EventProperty::text($event->__get('UID')) !== $uid) {
                continue;
            }
            $recurrenceId = $event->__get('RECURRENCE-ID');
            if ($recurrenceId instanceof ICalDateTime && ($date = $recurrenceId->getDateTime($utc)) !== null) {
                $excluded[$date->getTimestamp()] = true;
            }
        }

        // Sabre использует один генератор. Добавить RDATE отдельно.
        $series->remove('RDATE');
        if (!$series->__isset('RRULE')) {
            // Без RRULE оставить Sabre исходное вхождение DTSTART.
            $series->add('RRULE', 'FREQ=DAILY;COUNT=1');
        }
        $duration = $end->getTimestamp() - $start->getTimestamp();
        $template = clone $series;
        unset($template->RRULE, $template->EXDATE, $template->EXRULE, $template->DURATION);
        $excludedPeriods = [];
        foreach ($recurrence->additionalDates as $additionalDate) {
            $date = $additionalDate->start;
            $periodEnd = $additionalDate->end;
            if (isset($excluded[$date->getTimestamp()])) {
                continue;
            }
            $instanceEnd = $periodEnd ?? $date->setTimezone($utc)->modify('+' . $duration . ' seconds');
            if ($date >= $window->to || $instanceEnd <= $window->from) {
                if ($periodEnd !== null && $date < $window->to) {
                    // RDATE с периодом заменяет исходное вхождение даже вне окна.
                    $excludedPeriods[] = $date->setTimezone($utc)->format('Ymd\THis\Z');
                }
                continue;
            }
            $instance = clone $template;
            EventDates::write($instance, 'DTSTART', $date, $allDay);
            EventDates::write($instance, 'RECURRENCE-ID', $date, $allDay);
            if ($periodEnd !== null || $duration > 0 || $instance->__isset('DTEND')) {
                EventDates::write($instance, 'DTEND', $instanceEnd, $allDay);
            }
            $calendar->add($instance);
        }
        if ($excludedPeriods !== []) {
            $series->add('EXDATE', $excludedPeriods);
        }
    }
}

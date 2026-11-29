<?php

namespace AiphraCore\CalDav\Event\ICalendar;

use AiphraCore\CalDav\Event\EventTimezone;
use AiphraCore\Exceptions\{ProviderResponseException, ResourceNotFoundException, ValidationException};
use AiphraCore\Enums\EventStatus;
use AiphraCore\Objects\Events\{Event, Recurrence, RecurrentEvent};
use AiphraCore\Queries\DateRange;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Sabre\VObject\Component\{VCalendar, VEvent};
use Sabre\VObject\Property\ICalendar\DateTime as ICalDateTime;
use Sabre\VObject\Reader;

/**
 * Документ iCalendar и его события VEVENT.
 *
 * @internal
 */
final readonly class EventResource {
    private const OCCURRENCE = '#instance=';

    /**
     * Сохранить полный документ для записи исходных свойств.
     */
    private function __construct(private VCalendar $document, private ?EventTimezone $timezone) {}

    /**
     * Разобрать ресурс VCALENDAR.
     */
    public static function parse(string $body, ?EventTimezone $timezone = null): self {
        try {
            $calendar = Reader::read($body);
        } catch (Exception $error) {
            throw new ProviderResponseException('Invalid iCalendar response.', previous: $error);
        }
        if (!$calendar instanceof VCalendar) {
            throw new ProviderResponseException('Expected an iCalendar VCALENDAR.');
        }

        return new self($calendar, $timezone);
    }

    /**
     * Создать VCALENDAR с подтверждённым VEVENT.
     */
    public static function create(
        string $uid,
        string $title,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        ?string $description,
        ?string $location,
        bool $allDay,
        ?EventTimezone $timezone = null,
    ): self {
        EventDates::validate($start, $end, $allDay);
        $calendar = new VCalendar();
        $event = new VEvent($calendar, 'VEVENT', ['UID' => $uid, 'STATUS' => EventStatus::Confirmed->value]);
        self::writeDetails($event, $title, $description, $location);
        EventDates::write($event, 'DTSTART', $start, $allDay);
        EventDates::write($event, 'DTEND', $end, $allDay);
        $calendar->add($event);

        return new self($calendar, $timezone);
    }

    /**
     * Вернуть события. При заданном окне раскрыть повторы.
     *
     * @param array<string, Recurrence> $recurrences
     * @return iterable<Event>
     */
    private function events(string $url, ?DateRange $range, array $recurrences, bool $localAllDayDates = true): iterable {
        $base = $this->document->getBaseComponent('VEVENT');
        $components = $base === null || $range !== null ? $this->document->select('VEVENT') : [$base];
        if ($range !== null && $recurrences !== []) {
            $start = $base?->__get('DTSTART');
            if ($localAllDayDates && $this->timezone !== null && $start instanceof ICalDateTime && !$start->hasTime()) {
                $range = $this->timezone->allDayRange($range);
            }
            try {
                $components = RecurrenceExpander::expand($this->document, $range, $recurrences)->select('VEVENT');
            } catch (Exception $error) {
                throw new ProviderResponseException('Could not expand a recurring event.', previous: $error);
            }
        }

        foreach ($components as $component) {
            if ($component instanceof VEvent) {
                $uid = EventProperty::text($component->__get('UID')) ?? '';
                yield $this->model($component, $url, $recurrences[$uid] ?? null);
            }
        }
    }

    /**
     * Раскрыть повторы по интервалам и вернуть уникальные ID.
     *
     * @param list<DateRange> $windows
     * @return iterable<Event>
     */
    public function eventsInWindows(string $url, array $windows): iterable {
        $recurrences = RecurrenceParser::forCalendar($this->document);
        if (count($windows) < 2) {
            yield from $this->events($url, array_first($windows), $recurrences);

            return;
        }

        $seen = [];
        foreach ($windows as $window) {
            foreach ($this->events($url, $window, $recurrences) as $event) {
                if (!$window->overlaps($event->start, $event->end) || isset($seen[$event->id])) {
                    continue;
                }
                $seen[$event->id] = true;
                yield $event;
            }
        }
    }

    /**
     * Прочитать основное событие или вхождение по составному ID.
     */
    public function get(string $url, string $id): Event {
        $parts = explode(self::OCCURRENCE, $id, 2);
        if (count($parts) === 1) {
            $event = $this->base();

            return $this->model($event, $url, RecurrenceParser::forEvent($event));
        }
        if (!preg_match('/^-?\d+,(-?\d+)$/D', $parts[1], $matches)) {
            throw new ValidationException('Invalid event occurrence ID.');
        }
        try {
            $start = new DateTimeImmutable('@' . $matches[1]);
        } catch (Exception $error) {
            throw new ValidationException('Invalid event occurrence ID.', previous: $error);
        }
        // Второй timestamp хранит фактическое начало вхождения.
        $window = new DateRange($start, $start->modify('+1 second'));
        foreach ($this->events($url, $window, RecurrenceParser::forCalendar($this->document), localAllDayDates: false) as $event) {
            if ($event->id === $url . self::OCCURRENCE . $parts[1]) {
                return $event;
            }
        }
        throw new ResourceNotFoundException('Event occurrence not found.');
    }

    /**
     * Отделить URL iCalendar-ресурса от суффикса отдельного вхождения.
     */
    public static function resourceId(string $id): string {
        return explode(self::OCCURRENCE, $id, 2)[0];
    }

    /**
     * Обновить заданные свойства основного VEVENT.
     */
    public function update(
        ?string $title,
        ?DateTimeImmutable $start,
        ?DateTimeImmutable $end,
        ?string $description,
        ?string $location,
    ): void {
        $event = $this->base();
        if ($start !== null || $end !== null) {
            [$currentStart, $currentEnd, $allDay] = EventDates::read($event);
            EventDates::validate($start ?? $currentStart, $end ?? $currentEnd, $allDay);
            if ($start !== null) {
                // Смена пояса DTSTART меняет расчёт всей серии.
                $recurring = $event->__isset('RRULE') || $event->__isset('RDATE');
                EventDates::write($event, 'DTSTART', $start, $allDay, keepTimezone: $recurring);
            }
            if ($end !== null || !$event->__isset('DTEND')) {
                // Записать прежний конец явно, чтобы он сохранился при смене DTSTART.
                EventDates::write($event, 'DTEND', $end ?? $currentEnd, $allDay);
                $event->remove('DURATION');
            }
        }

        self::writeDetails($event, $title, $description, $location);
    }

    /**
     * Записать переданные текстовые свойства и обновить метки изменения.
     */
    private static function writeDetails(VEvent $event, ?string $title, ?string $description, ?string $location): void {
        foreach (['SUMMARY' => $title, 'DESCRIPTION' => $description, 'LOCATION' => $location] as $name => $value) {
            if ($value !== null) {
                $event->__set($name, $value);
            }
        }
        $now = gmdate('Ymd\THis\Z');
        $event->__set('DTSTAMP', $now);
        $event->__set('LAST-MODIFIED', $now);
    }

    /**
     * Вернуть полный iCalendar-документ для записи на сервер.
     */
    public function serialize(): string {
        return $this->document->serialize();
    }

    /**
     * Найти основной или первый доступный VEVENT.
     */
    private function base(): VEvent {
        $event = $this->document->getBaseComponent('VEVENT') ?? $this->document->__get('VEVENT');
        if (!$event instanceof VEvent) {
            throw new ProviderResponseException('iCalendar response is missing a VEVENT.');
        }

        return $event;
    }

    /**
     * Собрать модель с устойчивым ID и датами в выбранном поясе.
     */
    private function model(VEvent $event, string $seriesId, ?Recurrence $recurrence): Event {
        [$start, $end, $allDay] = EventDates::read($event);
        $identity = $event->__get('RECURRENCE-ID');
        $recurrenceId = $identity instanceof ICalDateTime ? $identity->getDateTime(new DateTimeZone('UTC')) : null;
        // Построить ID независимо от пояса отображения.
        $id = $recurrenceId === null ? $seriesId : $seriesId . self::OCCURRENCE . $recurrenceId->getTimestamp() . ',' . $start->getTimestamp();
        if ($this->timezone !== null) {
            $start = $this->timezone->display($start, $allDay);
            $end = $this->timezone->display($end, $allDay);
        }
        $attendees = [];
        foreach ($event->select('ATTENDEE') as $attendee) {
            $address = EventProperty::text($attendee) ?? '';
            $attendees[] = strncasecmp($address, 'mailto:', 7) === 0 ? substr($address, 7) : $address;
        }
        $title = EventProperty::text($event->__get('SUMMARY')) ?? '';
        $details = [
            'allDay' => $allDay,
            'status' => EventStatus::tryFrom(strtoupper(EventProperty::text($event->__get('STATUS')) ?? '')),
            'attendees' => $attendees,
            'description' => EventProperty::text($event->__get('DESCRIPTION')) ?? '',
            'location' => EventProperty::text($event->__get('LOCATION')),
            'nativeData' => $event->serialize(),
            'knownAbsentFields' => ['status', 'location'],
        ];

        return $recurrence === null && $recurrenceId === null
            ? new Event($id, $title, $start, $end, ...$details)
            : new RecurrentEvent($id, $title, $start, $end, $seriesId, $recurrence, $recurrenceId, ...$details);
    }
}

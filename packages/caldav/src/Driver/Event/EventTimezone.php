<?php

namespace AiphraCore\CalDav\Event;

use AiphraCore\Exceptions\InvalidConfigurationException;
use AiphraCore\Queries\DateRange;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Часовой пояс отображения и выборки событий на весь день.
 *
 * @internal
 */
final readonly class EventTimezone {
    private DateTimeZone $zone;
    private DateTimeZone $utc;

    /**
     * Подготовить пользовательский пояс и UTC.
     */
    public function __construct(DateTimeZone|string $timezone) {
        try {
            $this->zone = is_string($timezone) ? new DateTimeZone($timezone) : $timezone;
        } catch (Exception $error) {
            throw new InvalidConfigurationException('Invalid event timezone.', previous: $error);
        }
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * Перевести дату. Сохранить момент или календарный день.
     */
    public function display(DateTimeImmutable $date, bool $allDay): DateTimeImmutable {
        return $allDay ? new DateTimeImmutable($date->format('Y-m-d'), $this->zone) : $date->setTimezone($this->zone);
    }

    /**
     * Перенести границы локальных дней в UTC для поиска DATE.
     */
    public function allDayRange(DateRange $range): DateRange {
        if ($this->zone->getName() === 'UTC') {
            return $range;
        }

        // CalDAV и Sabre раскрывают DATE в UTC.
        $from = new DateTimeImmutable($range->from->setTimezone($this->zone)->format('Y-m-d'), $this->utc);
        $localEnd = $range->to->setTimezone($this->zone);
        $to = new DateTimeImmutable($localEnd->format('Y-m-d'), $this->utc);
        if ($localEnd->format('H:i:s.u') !== '00:00:00.000000' || $to <= $from) {
            $to = $to->modify('+1 day');
        }

        return new DateRange($from, $to);
    }

    /**
     * Объединить окно для DATE и событий со временем.
     */
    public function reportRange(DateRange $range): DateRange {
        $dates = $this->allDayRange($range);

        return new DateRange(min($range->from, $dates->from), max($range->to, $dates->to));
    }
}

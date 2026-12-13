<?php

namespace AiphraCore\Sync;

use AiphraCore\Exceptions\ValidationException;
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\Event;

/**
 * Общий индекс текущих событий. В каждой группе не более одного события от участника.
 */
final readonly class Difference {
    /**
     * Сохранить результат сравнения без записи во внешние календари.
     *
     * @param array<string, Calendar> $calendars
     * @param array<string, non-empty-array<string, Event>> $groups
     * @param list<Issue> $issues
     * @internal
     */
    public function __construct(public array $calendars, public array $groups, public array $issues) {}

    /**
     * Сопоставить точный заголовок и обе границы. Для целых дней сравнивать даты, для остальных моменты.
     */
    public static function key(Event $event): string {
        $format = $event->allDay ? 'Y-m-d' : 'U.u';

        return serialize([$event->title, $event->allDay, $event->start->format($format), $event->end->format($format)]);
    }

    /**
     * Сравнить переносимые поля без локальных ID, служебных данных и поясов отображения.
     */
    public static function version(Event $event): string {
        return serialize([self::key($event), $event->description, $event->location ?? '']);
    }

    /**
     * Вернуть по одному образцу для каждого ключа, отсутствующего у получателя.
     *
     * @return list<Event>
     */
    public function missingIn(string $calendar): array {
        if (!isset($this->calendars[$calendar]) || $this->issues !== []) {
            throw new ValidationException('A complete comparison and a known calendar are required.');
        }
        $missing = [];
        foreach ($this->groups as $copies) {
            if (!isset($copies[$calendar])) {
                $missing[] = array_first($copies);
            }
        }

        return $missing;
    }

    /**
     * Выбрать самую распространённую версию. При равенстве частот оставить решение потребителю.
     *
     * @param array<string, Event> $copies
     */
    public static function majority(array $copies): ?string {
        $counts = $sources = [];
        foreach ($copies as $name => $event) {
            $version = self::version($event);
            $sources[$version] ??= $name;
            $counts[$version] = ($counts[$version] ?? 0) + 1;
        }
        $best = $counts === [] ? [] : array_keys($counts, max($counts), true);

        return count($best) === 1 ? $sources[$best[0]] : null;
    }

    /**
     * Запомнить сравнимое состояние для проверки плана перед записью. Порядок выдачи не важен.
     *
     * @return array<string, array<string, string>>
     * @internal
     */
    public function state(): array {
        $state = [];
        foreach ($this->calendars as $name => $calendar) {
            $state[$name] = ['' => serialize([$calendar->id, $calendar->timezone, $calendar->eventPermissions])];
        }
        foreach ($this->groups as $key => $copies) {
            foreach ($copies as $name => $event) {
                $state[$name][$key] = serialize([$event::class, $event->id, self::version($event), $event->attendees, $event->status]);
            }
        }

        return $state;
    }
}

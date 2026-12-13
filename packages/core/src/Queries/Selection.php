<?php

namespace AiphraCore\Queries;

use AiphraCore\Enums\Operator;
use AiphraCore\Exceptions\UnsupportedFilterException;
use AiphraCore\Filters\Filter;
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\Event;
use Closure;
use DateTimeImmutable;

/**
 * Условия выборки и пагинация.
 */
final readonly class Selection {
    /**
     * @var list<non-empty-list<Filter>>
     */
    public array $groups;

    /**
     * Подготовить группы фильтров. Между группами И, внутри ИЛИ.
     *
     * @param list<non-empty-list<Filter>> $groups
     */
    public function __construct(
        array $groups = [],
        public ?int $limit = null,
        public int $offset = 0,
        private ?Closure $guard = null,
    ) {
        foreach ($groups as $groupIndex => $group) {
            foreach ($group as $index => $filter) {
                if ($filter->field !== 'id') {
                    continue;
                }
                // Привести ID к формату моделей для запроса и сравнения.
                $values = array_map(static fn (mixed $id): mixed => is_int($id) ? (string) $id : $id, $filter->value);
                if ($values !== $filter->value) {
                    $groups[$groupIndex][$index] = new Filter($filter->field, $filter->operator, $values);
                }
            }
        }
        $this->groups = $groups;
    }

    /**
     * Собрать ID для адресного чтения. Null снимает ограничение по ID.
     *
     * @return list<string>|null
     */
    public function candidateIds(): ?array {
        $ids = null;
        foreach ($this->groups as $group) {
            $groupIds = [];
            foreach ($group as $filter) {
                $values = match ($filter->operator) {
                    Operator::Equals => array_slice($filter->value, 0, 1),
                    Operator::In => $filter->value,
                    default => null,
                };
                if ($filter->field !== 'id' || $values === null) {
                    continue 2;
                }
                $stringIds = array_filter($values, is_string(...));
                if ($stringIds !== $values) {
                    continue 2;
                }
                array_push($groupIds, ...$stringIds);
            }
            // Объединить ID внутри группы и пересечь с другими группами.
            $ids = array_values($ids === null ? array_unique($groupIds) : array_intersect($ids, $groupIds));
            if ($ids === []) {
                return [];
            }
        }

        return $ids;
    }

    /**
     * Выдать совпавшие элементы в пределах текущей страницы.
     *
     * @template T
     * @param iterable<T> $items
     * @param Closure(T): (Calendar|Event) $model
     * @return iterable<T>
     */
    public function select(iterable $items, Closure $model): iterable {
        if ($this->limit === 0) {
            return;
        }
        $offset = $this->offset;
        $count = 0;
        foreach ($items as $item) {
            if (!$this->matches($model($item))) {
                continue;
            }
            if ($offset > 0) {
                --$offset;
                continue;
            }
            yield $item;
            if (++$count === $this->limit) {
                return;
            }
        }
    }

    /**
     * Проверить группы и сообщить о данных, которых не хватает для решения.
     */
    public function matches(Calendar|Event $item): bool {
        $missing = null;
        foreach ($this->groups as $group) {
            $unknown = null;
            foreach ($group as $filter) {
                $match = self::matchesFilter($filter, $item);
                if ($match === true) {
                    continue 2;
                }
                if ($match === null) {
                    $unknown = $filter->field;
                }
            }
            if ($unknown === null) {
                return false;
            }
            $missing = $unknown;
        }
        // Учитывать пропущенные поля только у возможных совпадений.
        if ($missing !== null) {
            throw new UnsupportedFilterException("The source did not supply data for the filter on {$missing}.");
        }

        return $this->guard === null || ($this->guard)($item) === true;
    }

    /**
     * Проверить условие. Null означает нехватку данных.
     */
    private static function matchesFilter(Filter $filter, Calendar|Event $item): ?bool {
        $value = array_first($filter->value);
        if ($filter->field === 'date' && $filter->operator === Operator::Between) {
            return $item instanceof Event && $value instanceof DateRange && $value->overlaps($item->start, $item->end);
        }

        $actual = $item->{$filter->field} ?? null;
        if ($actual === null) {
            return $item instanceof Event && $item->isKnownAbsent($filter->field) ? false : null;
        }

        return match ($filter->operator) {
            Operator::Equals => $actual === $value,
            Operator::In => in_array($actual, $filter->value, true),
            Operator::Contains => is_string($actual) && is_string($value) && str_contains($actual, $value),
            Operator::Has => is_array($actual) && in_array($value, $actual, true),
            Operator::Between => $actual instanceof DateTimeImmutable && $value instanceof DateRange && $value->contains($actual),
        };
    }

    /**
     * Собрать одно окно для серверного фильтра.
     */
    public function candidateRange(): ?DateRange {
        return DateRange::cover($this->candidateWindows());
    }

    /**
     * Выбрать группу с самым узким общим окном и слить соседние периоды.
     *
     * @return list<DateRange>
     */
    public function candidateWindows(): array {
        $best = [];
        $bestSize = INF;
        foreach ($this->groups as $group) {
            $ranges = [];
            foreach ($group as $filter) {
                $range = array_first($filter->value);
                if ($filter->field !== 'date' || $filter->operator !== Operator::Between || !$range instanceof DateRange) {
                    continue 2;
                }
                $ranges[] = $range;
            }

            // Длинное событие может пересекать разные периоды каждой группы.
            $window = DateRange::cover($ranges);
            if ($window !== null && ($size = $window->to->getTimestamp() - $window->from->getTimestamp()) < $bestSize) {
                $best = $ranges;
                $bestSize = $size;
            }
        }

        return DateRange::merge($best);
    }
}

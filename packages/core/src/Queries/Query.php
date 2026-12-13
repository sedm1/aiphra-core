<?php

namespace AiphraCore\Queries;

use AiphraCore\Exceptions\ValidationException;
use AiphraCore\Filters\Filter;
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\Event;
use BackedEnum;
use Closure;

/**
 * Запрос с фильтрами, пагинацией и значениями записи. Настройки возвращают копию.
 *
 * @template TResult of Calendar|Event
 */
abstract class Query {
    /**
     * @var list<non-empty-list<Filter>>
     */
    private array $groups = [];
    /**
     * @var array<array-key, mixed>
     */
    protected array $values = [];
    private ?int $limit = null;
    private int $offset = 0;
    /**
     * @var (Closure(TResult): bool)|null
     */
    private ?Closure $guard = null;

    /**
     * Задать фильтры. Между группами И, внутри ИЛИ.
     *
     * @param Filter|list<Filter|non-empty-list<Filter>> $filters
     */
    public function setFilters(Filter|array $filters): static {
        $groups = [];
        foreach ($filters instanceof Filter ? [$filters] : $filters as $filter) {
            $groups[] = $filter instanceof Filter ? [$filter] : $filter;
        }

        return clone($this, ['groups' => $groups]);
    }

    /**
     * Задать значения записи. Для enum использовать пары поля и значения.
     *
     * @param array<string, mixed>|list<array{BackedEnum, mixed}> $values
     */
    public function set(array $values): static {
        $fields = [];
        foreach ($values as $field => $value) {
            if (is_int($field)) {
                if (!is_array($value) || !array_is_list($value) || count($value) !== 2 || !$value[0] instanceof BackedEnum) {
                    throw new ValidationException('Expected a pair [field enum, value].');
                }
                [$fieldCase, $value] = $value;
                $field = $fieldCase->value;
            }
            $fields[$field] = $value;
        }

        return clone($this, ['values' => $fields]);
    }

    /**
     * Задать лимит после фильтрации. Ноль пропускает запрос.
     */
    public function limit(int $limit): static {
        if ($limit < 0) {
            throw new ValidationException('Limit cannot be negative.');
        }

        return clone($this, ['limit' => $limit]);
    }

    /**
     * Пропустить заданное число записей после проверки фильтров.
     */
    public function offset(int $offset): static {
        if ($offset < 0) {
            throw new ValidationException('Offset cannot be negative.');
        }

        return clone($this, ['offset' => $offset]);
    }

    /**
     * Дополнительно проверить выбранную версию записи, в том числе при повторном чтении перед записью.
     *
     * @param Closure(TResult): bool $guard
     */
    public function guard(Closure $guard): static {
        return clone($this, ['guard' => $guard]);
    }

    /**
     * Прочитать список подходящих записей.
     *
     * @return list<TResult>
     */
    public function get(): array {
        if ($this->limit === 0) {
            return [];
        }

        $selection = $this->selection();

        return iterator_to_array($selection->select($this->fetch($selection), static fn (Calendar|Event $item): Calendar|Event => $item), false);
    }

    /**
     * Прочитать кандидатов через драйвер с доступными серверными фильтрами.
     *
     * @return iterable<TResult>
     */
    abstract protected function fetch(Selection $selection): iterable;

    /**
     * Собрать фильтры и параметры страницы.
     */
    final protected function selection(): Selection {
        return new Selection($this->groups, $this->limit, $this->offset, $this->guard);
    }
}

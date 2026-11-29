<?php

namespace AiphraCore\Filters;

use AiphraCore\Enums\Operator;
use BackedEnum;

/**
 * Условие фильтрации по полю.
 */
final readonly class Filter {
    public string $field;

    /**
     * @var list<mixed>
     */
    public array $value;

    /**
     * Задать поле, оператор и список значений.
     *
     * @param array<mixed> $value
     */
    public function __construct(string|BackedEnum $field, public Operator $operator, array $value) {
        $key = $field instanceof BackedEnum ? $field->value : $field;
        $this->field = is_int($key) ? (string) $key : $key;
        $this->value = array_values($value);
    }
}

<?php

/**
 * Проверить строгое равенство значений.
 */
function same(mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

/**
 * Проверить тип исключения.
 *
 * @param class-string<Throwable> $class
 */
function raises(string $class, callable $callback): void {
    try {
        $callback();
    } catch (Throwable $exception) {
        if (!$exception instanceof $class) {
            throw $exception;
        }

        return;
    }
    throw new RuntimeException('Expected exception: ' . $class);
}

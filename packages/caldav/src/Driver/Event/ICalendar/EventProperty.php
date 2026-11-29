<?php

namespace AiphraCore\CalDav\Event\ICalendar;

use AiphraCore\Exceptions\ProviderResponseException;
use Sabre\VObject\Property;

/**
 * Текстовые значения из узлов iCalendar.
 *
 * @internal
 */
final class EventProperty {
    /**
     * Прочитать текст свойства. Для отсутствующего свойства вернуть null.
     */
    public static function text(mixed $node): ?string {
        if ($node === null) {
            return null;
        }
        $value = $node instanceof Property ? ($node->getValue() ?? '') : null;
        if (!is_string($value)) {
            throw new ProviderResponseException('Expected a text property in VEVENT.');
        }

        return $value;
    }
}

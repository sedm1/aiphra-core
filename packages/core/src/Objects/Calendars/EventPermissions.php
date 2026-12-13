<?php

namespace AiphraCore\Objects\Calendars;

/**
 * Известные права на события конкретного календаря.
 */
final readonly class EventPermissions {
    /**
     * Указать разрешённые операции. Окончательное решение принимает источник при записи.
     */
    public function __construct(
        public bool $create,
        public bool $update,
        public bool $delete,
    ) {}
}

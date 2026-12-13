<?php

namespace AiphraCore\Sync;

use AiphraCore\Objects\Events\{Event, EventData};

/**
 * Изменение одной записи. ID источника не передаётся при создании у получателя.
 */
final readonly class Operation {
    public Action $action;

    /**
     * Определить действие по состоянию у получателя и требуемому образцу.
     *
     * @internal
     */
    public function __construct(
        public string $target,
        public ?Event $before,
        public ?string $source,
        public ?Event $after,
    ) {
        $this->action = match (true) {
            $before === null => Action::Create,
            $after === null => Action::Delete,
            default => Action::Update,
        };
    }

    /**
     * Получить только общие поля записи для предварительной проверки.
     */
    public function data(): ?EventData {
        $event = $this->after;

        return $event === null ? null : new EventData(
            $event->title, $event->start, $event->end, $event->allDay, $event->description, $event->location,
        );
    }
}

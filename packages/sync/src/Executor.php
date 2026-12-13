<?php

namespace AiphraCore\Sync;

use AiphraCore\Enums\{EventStatus, Operator};
use AiphraCore\Exceptions\{ProviderResponseException, UnsupportedOperationException};
use AiphraCore\Filters\Filter;
use AiphraCore\Objects\Calendars\Calendar;
use AiphraCore\Objects\Events\{Event, RecurrentEvent};
use AiphraCore\Queries\{EventMutations, EventQuery};
use AiphraCore\Sources\CalendarReader;
use Exception;

/**
 * Проверки и применение плана через публичный API источников.
 *
 * @internal
 */
final readonly class Executor {
    /**
     * Подключить участников и режим проверки известных прав.
     *
     * @param array<string, CalendarReader<EventQuery<*>>> $calendars
     */
    public function __construct(private array $calendars, private bool $requireKnownPermissions) {}

    /**
     * Проверить все операции группы до первой записи.
     *
     * @param array<string, Calendar> $metadata
     * @return list<Issue>
     */
    public function check(Plan $plan, array $metadata): array {
        $issues = $plan->issues;
        foreach ($plan->operations as $index => $operation) {
            $name = $operation->target;
            $query = $this->calendars[$name]->events();
            $id = $operation->before->id ?? $operation->after?->id;
            $permissions = $metadata[$name]->eventPermissions;
            if (!$query instanceof EventMutations) {
                $issues[] = new Issue(Problem::ReadOnly, $name, $id, $index);
                continue;
            }
            if ($permissions === null && $this->requireKnownPermissions) {
                $issues[] = new Issue(Problem::UnknownPermissions, $name, $id, $index);
                continue;
            }
            if ($permissions !== null && !$permissions->{$operation->action->value}) {
                $issues[] = new Issue(Problem::Forbidden, $name, $id, $index);
                continue;
            }
            try {
                foreach ([$operation->before, $operation->after] as $event) {
                    if ($event instanceof RecurrentEvent || ($event->attendees ?? []) !== []
                        || ($event->status ?? EventStatus::Confirmed) !== EventStatus::Confirmed) {
                        throw new UnsupportedOperationException('Cannot safely transfer series, attendees or non-confirmed events.');
                    }
                }
                $query->validateWrite($operation->before, $operation->data());
            } catch (Exception $error) {
                $issues[] = new Issue(Problem::Unsupported, $name, $id, $index, $error);
            }
        }

        return $issues;
    }

    /**
     * Остановиться после первого отказа. Не повторять запрос с неизвестным результатом.
     */
    public function execute(Plan $plan): Result {
        $succeeded = [];
        foreach ($plan->operations as $index => $operation) {
            try {
                $query = $this->calendars[$operation->target]->events();
                if (!$query instanceof EventMutations) {
                    throw new UnsupportedOperationException('The calendar is read-only.');
                }
                $succeeded[$index] = $this->write($query, $operation);
            } catch (Exception $error) {
                $id = $operation->before->id ?? $operation->after?->id;
                $issue = new Issue(Problem::WriteFailed, $operation->target, $id, $index, $error);

                return new Result($succeeded, [$issue], count($plan) - $index - 1);
            }
        }

        return new Result($succeeded, [], 0);
    }

    /**
     * Создать копию или изменить ровно одну выбранную запись исходным запросом провайдера.
     *
     * @param EventQuery<*>&EventMutations $query
     */
    private function write(EventQuery&EventMutations $query, Operation $operation): Event {
        $before = $operation->before;
        $after = $operation->after;
        if ($after !== null) {
            $fields = [
                'title' => $after->title,
                'start' => $after->start,
                'end' => $after->end,
                'description' => $after->description,
                'location' => $after->location ?? '',
            ];
            if ($before === null || $before->allDay !== $after->allDay) {
                $fields['allDay'] = $after->allDay;
            }
            $query = $query->set($fields);
        }

        if ($before === null) {
            $event = $query->add();
        } else {
            // За время между проверкой всей группы и адресным GET событие могло измениться.
            $selected = $query->setFilters(new Filter('id', Operator::Equals, [$before->id]))
                ->guard(static fn (Event $current): bool => !$current instanceof RecurrentEvent
                    && $current->status === $before->status && $current->attendees === $before->attendees
                    && Difference::version($current) === Difference::version($before));
            $result = $after === null ? $selected->del() : $selected->edit();
            if (isset($result->failed[$before->id])) {
                throw $result->failed[$before->id];
            }
            $event = $result->succeeded[$before->id] ?? throw new ProviderResponseException('The selected event is no longer available.');
        }
        if ($after !== null && Difference::version($event) !== Difference::version($after)) {
            throw new ProviderResponseException('The provider returned different event fields.');
        }

        return $event;
    }
}

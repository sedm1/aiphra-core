<?php

namespace AiphraCore\Sync;

use AiphraCore\Exceptions\{InvalidConfigurationException, ValidationException};
use AiphraCore\Objects\Events\Event;
use AiphraCore\Queries\EventQuery;
use AiphraCore\Sources\CalendarReader;
use Closure;
use Exception;
use WeakMap;

/**
 * Сравнение текущего состояния календарей, построение и явное применение плана.
 */
final readonly class Synchronizer {
    private Executor $executor;
    /**
     * @var WeakMap<Plan, array<string, array<string, string>>>
     */
    private WeakMap $pending;

    /**
     * Задать уникальные имена участников и при необходимости собственный устойчивый ключ события.
     *
     * @param array<string, CalendarReader<EventQuery<*>>> $calendars
     * @param (Closure(Event): string)|null $key
     * @param (Closure(non-empty-array<string, Event>): bool)|null $include Отбирать ключ целиком, со всеми копиями.
     */
    public function __construct(
        private array $calendars,
        private ?Closure $key = null,
        bool $requireKnownPermissions = false,
        private ?Closure $include = null,
    ) {
        self::validateParticipants($calendars);
        $this->executor = new Executor($this->calendars, $requireKnownPermissions);
        $this->pending = new WeakMap();
    }

    /**
     * Проверить состав группы до обращения к источникам.
     *
     * @param array<mixed> $calendars
     */
    private static function validateParticipants(array $calendars): void {
        if (count($calendars) < 2) {
            throw new InvalidConfigurationException('Synchronization requires at least two calendars.');
        }
        $seen = [];
        foreach ($calendars as $name => $calendar) {
            if (!is_string($name) || trim($name) === '' || !$calendar instanceof CalendarReader) {
                throw new InvalidConfigurationException('Use named calendar readers as participants.');
            }
            $reference = $calendar->connectionKey();
            if (isset($seen[$reference])) {
                throw new InvalidConfigurationException("Duplicate calendar: $name.");
            }
            $seen[$reference] = true;
        }
    }

    /**
     * Сравнить все календари, включая доступные только для чтения.
     */
    public function diff(): Difference {
        return $this->read(array_keys($this->calendars));
    }

    /**
     * Добавить недостающее каждому получателю. По умолчанию существующие копии остаются без изменений.
     * Явный обработчик unify возвращает имя источника общей версии или null для конфликта.
     *
     * @param list<string>|null $into
     * @param (Closure(array<string, Event>): ?string)|null $unify
     */
    public function merge(?array $into = null, ?Closure $unify = null): Plan {
        $targets = $this->targets($into ?? array_keys($this->calendars));
        $diff = $this->diff();

        return $this->prepare($diff, (new Planner($diff, $targets))->merge($unify));
    }

    /**
     * Перенести только отсутствующие события одного источника без удаления или замены.
     *
     * @param string|list<string> $to
     */
    public function import(string $from, string|array $to): Plan {
        return $this->transfer($from, $to, true);
    }

    /**
     * Спланировать точное воспроизведение переносимых полей источника с удалением лишних ключей.
     *
     * @param string|list<string> $to
     */
    public function mirror(string $from, string|array $to): Plan {
        return $this->transfer($from, $to, false);
    }

    /**
     * Перепроверить участников до записи. Для удаления требуется явное подтверждение.
     */
    public function apply(Plan $plan, bool $allowDeletes = false): Result {
        if (!$plan->canApply()) {
            return new Result([], $plan->issues, count($plan));
        }
        $expected = $this->pending[$plan] ?? null;
        if ($expected === null) {
            return new Result([], [new Issue(Problem::StalePlan)], count($plan));
        }
        if (!$allowDeletes && $plan->count(Action::Delete) > 0) {
            return new Result([], [new Issue(Problem::DeleteConfirmation)], count($plan));
        }

        // Не повторять даже частично применённый план. Следующий запуск читает реальные данные.
        unset($this->pending[$plan]);
        if (count($plan) === 0) {
            return new Result([], [], 0);
        }
        $fresh = $this->read(array_keys($expected));
        if ($fresh->issues !== []) {
            return new Result([], $fresh->issues, count($plan));
        }
        $issues = $this->executor->check($plan, $fresh->calendars);
        if ($issues !== []) {
            return new Result([], $issues, count($plan));
        }
        foreach ($fresh->state() as $name => $state) {
            // Значения сериализованы, порядок элементов ассоциативного массива не важен.
            if ($state != $expected[$name]) {
                return new Result([], [new Issue(Problem::StalePlan, $name)], count($plan));
            }
        }

        return $this->executor->execute($plan);
    }

    /**
     * Читать только источник и заданных получателей. Остальные подключения не участвуют.
     *
     * @param string|list<string> $to
     */
    private function transfer(string $from, string|array $to, bool $addOnly): Plan {
        $targets = $this->targets(is_string($to) ? [$to] : $to);
        if (!isset($this->calendars[$from]) || in_array($from, $targets, true)) {
            throw new InvalidConfigurationException('Select a known source distinct from every destination.');
        }
        $diff = $this->read([$from, ...$targets]);

        return $this->prepare($diff, (new Planner($diff, $targets))->mirror($from, $addOnly));
    }

    /**
     * Проверить имена получателей до запросов к провайдерам.
     *
     * @param array<mixed> $names
     * @return list<string>
     */
    private function targets(array $names): array {
        if ($names === [] || !array_is_list($names)) {
            throw new InvalidConfigurationException('Specify a non-empty list of destinations.');
        }
        $seen = [];
        foreach ($names as $name) {
            if (!is_string($name) || !isset($this->calendars[$name]) || isset($seen[$name])) {
                throw new InvalidConfigurationException('Each destination must be a known calendar listed once.');
            }
            $seen[$name] = true;
        }

        return array_keys($seen);
    }

    /**
     * Проверить все записи и запомнить состояние только на время жизни готового плана.
     */
    private function prepare(Difference $diff, Plan $proposal): Plan {
        $issues = $this->executor->check($proposal, $diff->calendars);
        if ($issues !== []) {
            return new Plan($proposal->operations, $issues);
        }
        $this->pending[$proposal] = $diff->state();

        return $proposal;
    }

    /**
     * Прочитать полные снимки до расчёта. Отказ чтения не равнозначен пустому календарю.
     *
     * @param list<string> $names
     */
    private function read(array $names): Difference {
        $metadata = $groups = $issues = [];
        foreach ($names as $name) {
            $calendar = $this->calendars[$name];
            try {
                $metadata[$name] = $calendar->get();
                $events = $calendar->events()->get();
            } catch (Exception $error) {
                $issues[] = new Issue(Problem::ReadFailed, $name, error: $error);
                continue;
            }

            $seen = [];
            foreach ($events as $event) {
                $key = $this->key === null ? Difference::key($event) : ($this->key)($event);
                if ($key === '' || $event->id === '') {
                    $issues[] = new Issue(Problem::Unsupported, $name, $event->id,
                        error: new ValidationException('Event ID and comparison key must be non-empty strings.'));
                    continue;
                }
                // Префикс сохраняет строковый тип числового ключа и отделяет его от метаданных.
                $key = 'event:' . $key;
                if (isset($seen[$event->id]) || isset($groups[$key][$name])) {
                    $issues[] = new Issue(Problem::Duplicate, $name, $event->id);
                    continue;
                }
                $seen[$event->id] = true;
                $groups[$key][$name] = $event;
            }
        }

        // Исключение отдельной копии могло бы ошибочно запланировать удаление остальных в зеркале.
        if ($issues === [] && $this->include !== null) {
            $groups = array_filter($groups, $this->include);
        }

        return new Difference($metadata, $groups, $issues);
    }
}

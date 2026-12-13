<?php

namespace AiphraCore\Sync;

use AiphraCore\Objects\Events\Event;
use Closure;

/**
 * Построение плана по полному индексу без обращений к источникам.
 *
 * @internal
 */
final readonly class Planner {
    /**
     * Задать получателей. Остальные календари участвуют только в чтении.
     *
     * @param list<string> $targets
     */
    public function __construct(private Difference $diff, private array $targets) {}

    /**
     * Дополнить объединение. Только явная стратегия разрешает менять уже имеющиеся версии.
     *
     * @param (Closure(array<string, Event>): ?string)|null $unify
     */
    public function merge(?Closure $unify = null): Plan {
        if ($this->diff->issues !== []) {
            return new Plan([], $this->diff->issues);
        }

        $operations = $issues = [];
        foreach ($this->diff->groups as $copies) {
            $source = $unify === null ? array_key_first($copies) : $unify($copies);
            if ($source === null || !isset($copies[$source])) {
                $issues[] = new Issue(Problem::Conflict, array_key_first($copies), array_first($copies)->id);
                continue;
            }

            // Ровно одна вставка на отсутствующую пару (ключ, получатель).
            $sample = $copies[$source];
            foreach ($this->targets as $target) {
                $current = $copies[$target] ?? null;
                if ($current === null || ($unify !== null && Difference::version($sample) !== Difference::version($current))) {
                    $operations[] = new Operation($target, $current, $source, $sample);
                }
            }
        }

        return new Plan($operations, $issues);
    }

    /**
     * Привести получателей к одному источнику. Удаления ставить после всех добавлений и правок.
     */
    public function mirror(string $source, bool $addOnly = false): Plan {
        if ($this->diff->issues !== []) {
            return new Plan([], $this->diff->issues);
        }

        $writes = $deletes = [];
        foreach ($this->diff->groups as $copies) {
            $sample = $copies[$source] ?? null;
            foreach ($this->targets as $target) {
                $current = $copies[$target] ?? null;
                if ($addOnly && $current !== null) {
                    continue;
                }
                if ($sample === null) {
                    if ($current !== null) {
                        $deletes[] = new Operation($target, $current, null, null);
                    }
                } elseif ($current === null || Difference::version($current) !== Difference::version($sample)) {
                    $writes[] = new Operation($target, $current, $source, $sample);
                }
            }
        }

        return new Plan([...$writes, ...$deletes], []);
    }
}

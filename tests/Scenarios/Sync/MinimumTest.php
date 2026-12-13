<?php

use AiphraCore\Sync\{Action, Difference, Problem};

require_once dirname(__DIR__, 3) . '/packages/sync/tests/Support/Calendars.php';

return [
    /**
     * Эталонный поиск в ширину от всех завершённых объединений.
     * Ребро в обратном направлении убирает копию, только если остаётся ещё один источник.
     */
    'Сверить план объединения с кратчайшими путями для всех 32 768 матриц 5 × 3' => static function (): void {
        $distance = array_fill(0, 1 << 15, -1);
        $queue = new SplQueue();
        for ($union = 0; $union < 8; ++$union) {
            $goal = 0;
            for ($i = 0; $i < 3; ++$i) {
                if ($union & (1 << $i)) {
                    $goal |= 31 << (5 * $i);
                }
            }
            $distance[$goal] = 0;
            $queue->enqueue($goal);
        }
        while (!$queue->isEmpty()) {
            $current = $queue->dequeue();
            for ($i = 0; $i < 3; ++$i) {
                $column = $current & (31 << (5 * $i));
                if (($column & ($column - 1)) === 0) {
                    continue;
                }
                while ($column !== 0) {
                    $bit = $column & -$column;
                    $column ^= $bit;
                    $previous = $current ^ $bit;
                    if ($distance[$previous] < 0) {
                        $distance[$previous] = $distance[$current] + 1;
                        $queue->enqueue($previous);
                    }
                }
            }
        }

        $names = ['one', 'two', 'three', 'four', 'five'];
        $events = [syncEvent('A'), syncEvent('B'), syncEvent('C')];
        $driver = new MemoryDriver(array_fill_keys($names, []));
        $sync = syncGroup($driver);
        foreach ($distance as $matrix => $minimum) {
            $driver->items = array_fill_keys($names, []);
            foreach ($names as $i => $name) {
                foreach ($events as $j => $event) {
                    if ($matrix & (1 << (5 * $j + $i))) {
                        $driver->items[$name][] = $event;
                    }
                }
            }
            $plan = $sync->merge();
            same($minimum, $plan->minimum());
            // Проверить достижимость, включая выбор источника и отсутствие лишних копий.
            $final = $matrix;
            foreach ($plan->operations as $operation) {
                same(Action::Create, $operation->action);
                $column = 5 * array_search($operation->after, $events, true);
                $source = 1 << ($column + array_search($operation->source, $names, true));
                $target = 1 << ($column + array_search($operation->target, $names, true));
                same($source, $matrix & $source);
                same(0, $final & $target);
                $final |= $target;
            }
            same(0, $distance[$final]);
        }
    },
    /**
     * Вершина задана тремя цифрами в основании 4. Для каждого ключа возможны отсутствие и три версии.
     * Каждое ребро меняет ровно одну цифру.
     */
    'Сверить зеркало с кратчайшими путями для всех 4 096 пар снимков' => static function (): void {
        $driver = new MemoryDriver(['source' => [], 'target' => []]);
        $sync = syncGroup($driver);
        $states = [];
        for ($state = 0; $state < 64; ++$state) {
            $items = [];
            foreach (['A' => 1, 'B' => 4, 'C' => 16] as $title => $factor) {
                $digit = intdiv($state, $factor) % 4;
                if ($digit !== 0) {
                    $items[] = syncEvent($title, "version-$digit");
                }
            }
            $states[] = $items;
        }
        foreach ($states as $source => $items) {
            $distance = array_fill(0, 64, -1);
            $distance[$source] = 0;
            $queue = new SplQueue();
            $queue->enqueue($source);
            while (!$queue->isEmpty()) {
                $current = $queue->dequeue();
                foreach ([1, 4, 16] as $factor) {
                    $digit = intdiv($current, $factor) % 4;
                    for ($i = 0; $i < 4; ++$i) {
                        $previous = $current + ($i - $digit) * $factor;
                        if ($distance[$previous] < 0) {
                            $distance[$previous] = $distance[$current] + 1;
                            $queue->enqueue($previous);
                        }
                    }
                }
            }
            $driver->items['source'] = $items;
            foreach ($states as $target => $before) {
                $driver->items['target'] = $before;
                $plan = $sync->mirror('source', 'target');
                same($distance[$target], $plan->minimum());
                same(true, $sync->apply($plan, allowDeletes: true)->successful());
                same(0, $sync->mirror('source', 'target')->minimum());
            }
        }
    },
    'Для 992 сочетаний источников и получателей перечислить все допустимые конечные множества' => static function (): void {
        $names = ['one', 'two', 'three', 'four', 'five'];
        $event = syncEvent('A');
        $driver = new MemoryDriver(array_fill_keys($names, []));
        $sync = syncGroup($driver);
        for ($targets = 1; $targets < 32; ++$targets) {
            $into = [];
            foreach ($names as $i => $name) {
                if ($targets & (1 << $i)) {
                    $into[] = $name;
                }
            }
            for ($start = 0; $start < 32; ++$start) {
                foreach ($names as $i => $name) {
                    $driver->items[$name] = ($start & (1 << $i)) ? [$event] : [];
                }
                $minimum = $start === 0 ? 0 : PHP_INT_MAX;
                for ($end = 1; $end < 32; ++$end) {
                    if (($end & $start) === $start && ($end & $targets) === $targets) {
                        $minimum = min($minimum, substr_count(decbin($start ^ $end), '1'));
                    }
                }
                same($minimum, $sync->merge(into: $into)->minimum());
            }
        }
    },
    'Сверить стратегию большинства с перебором общих версий для 1 024 состояний' => static function (): void {
        $names = ['one', 'two', 'three', 'four', 'five'];
        $driver = new MemoryDriver(array_fill_keys($names, []));
        $sync = syncGroup($driver);
        for ($start = 0; $start < 1024; ++$start) {
            $versions = [];
            foreach ($names as $i => $name) {
                $digit = ($start >> (2 * $i)) & 3;
                $versions[] = $digit;
                $driver->items[$name] = $digit === 0 ? [] : [syncEvent('A', "v$digit")];
            }
            $costs = [];
            foreach ([1, 2, 3] as $goal) {
                if (in_array($goal, $versions, true)) {
                    $costs[$goal] = count(array_filter($versions, static fn (int $digit): bool => $digit !== $goal));
                }
            }
            $minimum = $costs === [] ? 0 : min($costs);
            $plan = $sync->merge(unify: Difference::majority(...));
            if (count(array_keys($costs, $minimum, true)) > 1) {
                same(Problem::Conflict, $plan->issues[0]->problem);
                same(null, $plan->minimum());
            } else {
                same($minimum, $plan->minimum());
            }
        }
    },
];

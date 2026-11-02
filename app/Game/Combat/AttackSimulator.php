<?php

namespace App\Game\Combat;

use App\Enums\TaskStrategy;
use App\Models\Modifier;
use App\Models\Task;
use App\OpenDice\DiceRoller;
use App\OpenDice\RollMinimum;
use App\OpenDice\RollResult;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class AttackSimulator {
    public function __construct(
        private readonly DiceRoller $dice,
    ) {}

    /**
     * @param  Collection<int, Modifier>|iterable<int, Modifier>  $modifiers
     */
    public function simulate(Task $task, iterable $modifiers = []): AttackSimulation {
        $formula = $task->attack_roll;

        if (! is_string($formula) || $formula === '') {
            throw new InvalidArgumentException("Task #{$task->id} is missing an attack_roll formula.");
        }

        $modifierRolls = [];

        foreach ($modifiers as $modifier) {
            if (! $modifier instanceof Modifier) {
                continue;
            }

            if ($modifier->additional_roll === null || $modifier->additional_roll === '') {
                continue;
            }

            $modifierRolls[] = $modifier;
        }

        $requests = [
            ['formula' => $formula],
            ...array_map(
                static fn (Modifier $modifier): array => ['formula' => (string) $modifier->additional_roll],
                $modifierRolls,
            ),
        ];

        $results = $this->dice->rollBatch($requests);
        $main = $this->toSimulatedRoll($results[0]);

        $simulatedModifiers = [];

        foreach ($modifierRolls as $index => $modifier) {
            $simulatedModifiers[] = new ModifierSimulatedRoll(
                modifier: $modifier,
                roll: $this->toSimulatedRoll($results[$index + 1]),
            );
        }

        $actualTotal = $main->actual;
        $minimumTotal = $main->minimum;

        foreach ($simulatedModifiers as $simulatedModifier) {
            $actualTotal += $simulatedModifier->roll->actual;

            if ($simulatedModifier->modifier->impacts_minimum) {
                $minimumTotal += $simulatedModifier->roll->minimum;
            }
        }

        return new AttackSimulation(
            main: $main,
            modifiers: $simulatedModifiers,
            actualTotal: $actualTotal,
            minimumTotal: $minimumTotal,
        );
    }

    /**
     * @param  Collection<int, Modifier>|iterable<int, Modifier>  $modifiers
     */
    public function forecast(
        Task $task,
        iterable $modifiers,
        int $currentDefence,
        ?int $samples = null,
    ): AttackStatistics {
        $samples ??= (int) config('taskman-tactics.attack_statistics_samples');

        if ($samples < 1) {
            throw new InvalidArgumentException('Attack Statistics sample size must be at least 1.');
        }

        $modifierList = $modifiers instanceof Collection
            ? $modifiers
            : collect($modifiers);

        $rollSum = 0;
        $captures = 0;
        $failureCount = 0;
        $chipSum = 0;

        for ($i = 0; $i < $samples; $i++) {
            $attack = $this->simulate($task, $modifierList);
            $rollSum += $attack->actualTotal;

            if ($this->shouldCapture($attack, $currentDefence, $task->strategy)) {
                $captures++;

                continue;
            }

            $failureCount++;
            $chipSum += $this->failChip($attack, $task->strategy);
        }

        return new AttackStatistics(
            averageRoll: $rollSum / $samples,
            captureChance: $captures / $samples,
            averageChipOnFailure: $failureCount > 0 ? $chipSum / $failureCount : null,
            samples: $samples,
            currentDefence: $currentDefence,
        );
    }

    public function shouldCapture(
        AttackSimulation $attack,
        int $currentDefence,
        ?TaskStrategy $strategy,
    ): bool {
        if ($attack->actualTotal >= $currentDefence) {
            return true;
        }

        return $this->failChip($attack, $strategy) >= $currentDefence;
    }

    public function failChip(AttackSimulation $attack, ?TaskStrategy $strategy): int {
        return match ($strategy) {
            TaskStrategy::MachineGun => max(0, $attack->main->actual),
            default => max(1, $attack->minimumTotal),
        };
    }

    private function toSimulatedRoll(RollResult $result): SimulatedRoll {
        return new SimulatedRoll(
            formula: $result->formula,
            actual: $result->total,
            minimum: RollMinimum::fromResult($result),
            raw: $result,
        );
    }
}

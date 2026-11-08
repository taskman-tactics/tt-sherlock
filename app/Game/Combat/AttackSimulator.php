<?php

namespace App\Game\Combat;

use App\Enums\TaskStrategy;
use App\Models\Modifier;
use App\Models\Task;
use App\OpenDice\DiceRoller;
use App\OpenDice\Distribution;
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
        $formula = $this->attackFormula($task);
        $modifierRolls = $this->modifierRolls($modifiers);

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
     * Exact Attack Statistics over every Permutation of the attack roll and Modifier rolls.
     *
     * @param  Collection<int, Modifier>|iterable<int, Modifier>  $modifiers
     */
    public function forecast(Task $task, iterable $modifiers, int $currentDefence): AttackStatistics {
        $formula = $this->attackFormula($task);
        $modifierRolls = $this->modifierRolls($modifiers);

        $main = $this->dice->totalDistribution($formula);
        $modifierSum = Distribution::combine(...array_map(
            fn (Modifier $modifier) => $this->dice->totalDistribution((string) $modifier->additional_roll),
            $modifierRolls,
        ));
        $permutations = Distribution::permutationProduct(
            $main->totalPermutations,
            $modifierSum->totalPermutations,
        );

        $minimumTotal = RollMinimum::of($formula);

        foreach ($modifierRolls as $modifier) {
            if ($modifier->impacts_minimum) {
                $minimumTotal += RollMinimum::of((string) $modifier->additional_roll);
            }
        }

        $rollSum = 0.0;
        $captures = 0;
        $failures = 0;
        $chipSum = 0.0;

        foreach ($main->outcomes as $mainOutcome) {
            $chip = $this->chip($mainOutcome->total, $minimumTotal, $task->strategy);

            foreach ($modifierSum->outcomes as $modifierOutcome) {
                $weight = $mainOutcome->permutationCount * $modifierOutcome->permutationCount;
                $total = $mainOutcome->total + $modifierOutcome->total;
                $rollSum += (float) $total * $weight;

                if ($this->captures($total, $chip, $currentDefence)) {
                    $captures += $weight;

                    continue;
                }

                $failures += $weight;
                $chipSum += (float) $chip * $weight;
            }
        }

        return new AttackStatistics(
            averageRoll: $rollSum / $permutations,
            captureChance: $captures / $permutations,
            averageChipOnFailure: $failures > 0 ? $chipSum / $failures : null,
            permutations: $permutations,
            currentDefence: $currentDefence,
        );
    }

    public function shouldCapture(
        AttackSimulation $attack,
        int $currentDefence,
        ?TaskStrategy $strategy,
    ): bool {
        return $this->captures($attack->actualTotal, $this->failChip($attack, $strategy), $currentDefence);
    }

    public function failChip(AttackSimulation $attack, ?TaskStrategy $strategy): int {
        return $this->chip($attack->main->actual, $attack->minimumTotal, $strategy);
    }

    private function captures(int $total, int $chip, int $currentDefence): bool {
        return $total >= $currentDefence || $chip >= $currentDefence;
    }

    private function chip(int $mainTotal, int $minimumTotal, ?TaskStrategy $strategy): int {
        return match ($strategy) {
            TaskStrategy::MachineGun => max(0, $mainTotal),
            default => max(1, $minimumTotal),
        };
    }

    private function attackFormula(Task $task): string {
        $formula = $task->attack_roll;

        if (! is_string($formula) || $formula === '') {
            throw new InvalidArgumentException("Task #{$task->id} is missing an attack_roll formula.");
        }

        return $formula;
    }

    /**
     * @param  Collection<int, Modifier>|iterable<int, Modifier>  $modifiers
     * @return list<Modifier>
     */
    private function modifierRolls(iterable $modifiers): array {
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

        return $modifierRolls;
    }

    private function toSimulatedRoll(RollResult $result): SimulatedRoll {
        return new SimulatedRoll(
            formula: $result->formula,
            actual: $result->total,
            minimum: RollMinimum::of($result->formula),
            raw: $result,
        );
    }
}

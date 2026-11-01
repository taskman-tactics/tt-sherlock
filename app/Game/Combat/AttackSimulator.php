<?php

namespace App\Game\Combat;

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

    private function toSimulatedRoll(RollResult $result): SimulatedRoll {
        return new SimulatedRoll(
            formula: $result->formula,
            actual: $result->total,
            minimum: RollMinimum::fromResult($result),
            raw: $result,
        );
    }
}

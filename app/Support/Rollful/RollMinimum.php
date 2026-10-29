<?php

namespace App\Support\Rollful;

/**
 * Structural minimum for a Rollful/OpenDice result.
 *
 * Port of tt-tooling `rollDiceMin` / `rollGroupMin` in `dice.mts`:
 * per group, min face is 1 (positive sign) or -sides (negative sign),
 * times kept count times multiplier, plus the flat formula modifier.
 */
final class RollMinimum {
    public static function fromResult(RollfulResult $result): int {
        $minimum = $result->modifier;

        foreach ($result->dice as $group) {
            $minimum += self::groupMinimum($group);
        }

        return $minimum;
    }

    /**
     * @param  array{sides?: int, sign?: int, kept?: list<mixed>, multiplier?: int|float, ...}  $group
     */
    private static function groupMinimum(array $group): int {
        $sign = (int) ($group['sign'] ?? 1);
        $sides = (int) ($group['sides'] ?? 0);
        $kept = $group['kept'] ?? [];
        $multiplier = (int) ($group['multiplier'] ?? 1);

        if (! is_array($kept)) {
            $kept = [];
        }

        $minFace = $sign === 1 ? 1 : -$sides;

        return $minFace * count($kept) * $multiplier;
    }
}

<?php

// SPDX-License-Identifier: MIT
// Contest helper (not part of upstream OpenDice).

namespace App\OpenDice;

/**
 * Minimum roll for a formula: the lowest total among all of its Permutations,
 * read from the (cached) Roll Distribution.
 */
final class RollMinimum {
    /**
     * @param  array{advantage?: string, bonuses?: list<int|string>, tags?: iterable<mixed>}  $context
     */
    public static function of(string $formula, array $context = []): int {
        return Distribution::of($formula, $context)->minRoll;
    }
}

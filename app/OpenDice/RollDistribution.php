<?php

// SPDX-License-Identifier: MIT
// Distribution helper (not part of upstream OpenDice).

namespace App\OpenDice;

readonly class RollDistribution {
    /**
     * @param  list<RollOutcome>  $outcomes  One per reachable total, ascending by total
     */
    public function __construct(
        public int $totalPermutations,
        public array $outcomes,
        public int $minRoll,
    ) {}
}

<?php

// SPDX-License-Identifier: MIT
// Distribution helper (not part of upstream OpenDice).

namespace App\OpenDice;

readonly class RollOutcome {
    /**
     * @param  float  $probability  permutationCount / totalPermutations of the owning distribution
     */
    public function __construct(
        public int $total,
        public int $permutationCount,
        public float $probability,
    ) {}
}

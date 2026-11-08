<?php

namespace App\Game\Combat;

readonly class AttackStatistics {
    /**
     * @param  float  $averageRoll  Expected actualTotal over all Permutations
     * @param  float  $captureChance  Fraction of Permutations that would capture (0..1)
     * @param  float|null  $averageChipOnFailure  Expected failChip over non-capturing Permutations; null if none fail
     * @param  int  $permutations  Permutations of the attack roll and Modifier rolls together
     */
    public function __construct(
        public float $averageRoll,
        public float $captureChance,
        public ?float $averageChipOnFailure,
        public int $permutations,
        public int $currentDefence,
    ) {}
}

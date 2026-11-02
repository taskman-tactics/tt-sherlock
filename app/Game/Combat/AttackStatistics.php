<?php

namespace App\Game\Combat;

readonly class AttackStatistics {
    /**
     * @param  float  $averageRoll  Mean actualTotal over all samples
     * @param  float  $captureChance  Fraction of samples that would capture (0..1)
     * @param  float|null  $averageChipOnFailure  Mean failChip over non-capturing samples; null if none failed
     */
    public function __construct(
        public float $averageRoll,
        public float $captureChance,
        public ?float $averageChipOnFailure,
        public int $samples,
        public int $currentDefence,
    ) {}
}

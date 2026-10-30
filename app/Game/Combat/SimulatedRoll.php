<?php

namespace App\Game\Combat;

use App\OpenDice\RollResult;

readonly class SimulatedRoll {
    public function __construct(
        public string $formula,
        public int $actual,
        public int $minimum,
        public RollResult $raw,
    ) {}
}

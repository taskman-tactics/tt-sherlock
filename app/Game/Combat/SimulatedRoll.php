<?php

namespace App\Game\Combat;

use App\Support\Rollful\RollfulResult;

readonly class SimulatedRoll {
    public function __construct(
        public string $formula,
        public int $actual,
        public int $minimum,
        public RollfulResult $raw,
    ) {}
}

<?php

namespace App\Game\Combat;

use App\Models\Modifier;

readonly class ModifierSimulatedRoll {
    public function __construct(
        public Modifier $modifier,
        public SimulatedRoll $roll,
    ) {}
}

<?php

namespace App\Game\Combat;

readonly class AttackSimulation {
    /**
     * @param  list<ModifierSimulatedRoll>  $modifiers
     */
    public function __construct(
        public SimulatedRoll $main,
        public array $modifiers,
        public int $actualTotal,
        public int $minimumTotal,
    ) {}
}

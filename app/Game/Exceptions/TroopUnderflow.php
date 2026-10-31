<?php

namespace App\Game\Exceptions;

use App\Models\Team;
use RuntimeException;

class TroopUnderflow extends RuntimeException {
    public function __construct(
        public readonly Team $team,
        public readonly int $requestedDelta,
        public readonly int $available,
    ) {
        parent::__construct(
            "Team #{$team->id} has {$available} troops; applying {$requestedDelta} would go below zero.",
        );
    }
}

<?php

namespace App\Game\Exceptions;

use App\Models\Team;
use RuntimeException;

class PointsUnderflow extends RuntimeException {
    public function __construct(
        public readonly Team $team,
        public readonly int $requestedDelta,
        public readonly int $available,
    ) {
        parent::__construct(
            "Team #{$team->id} has {$available} points; applying {$requestedDelta} would go below zero.",
        );
    }
}

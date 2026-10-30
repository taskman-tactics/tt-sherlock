<?php

namespace App\Game\Exceptions;

use App\Models\Team;
use RuntimeException;

class InsufficientTroops extends RuntimeException {
    public function __construct(
        public readonly Team $team,
        public readonly int $required,
        public readonly int $available,
    ) {
        parent::__construct(
            "Team #{$team->id} has {$available} troops but needs {$required}.",
        );
    }
}

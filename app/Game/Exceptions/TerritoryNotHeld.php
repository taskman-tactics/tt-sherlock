<?php

namespace App\Game\Exceptions;

use App\Models\Team;
use App\Models\Territory;
use RuntimeException;

class TerritoryNotHeld extends RuntimeException {
    public function __construct(
        public readonly Territory $territory,
        public readonly ?Team $team,
    ) {
        $teamContext = $team !== null ? "team #{$team->id}" : 'no team';

        parent::__construct(
            "Territory #{$territory->id} is not held by {$teamContext}.",
        );
    }
}

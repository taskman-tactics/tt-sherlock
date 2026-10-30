<?php

namespace App\Game\Exceptions;

use App\Enums\PlayerType;
use App\Models\Player;
use RuntimeException;

class InvalidPlayerType extends RuntimeException {
    public function __construct(
        public readonly Player $player,
        public readonly PlayerType $expected,
    ) {
        parent::__construct(
            "Player #{$player->id} must be {$expected->value}, but is {$player->type->value}.",
        );
    }
}

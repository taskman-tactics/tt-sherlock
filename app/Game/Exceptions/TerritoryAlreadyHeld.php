<?php

namespace App\Game\Exceptions;

use App\Models\Submission;
use App\Models\Team;
use App\Models\Territory;
use RuntimeException;

class TerritoryAlreadyHeld extends RuntimeException {
    public function __construct(
        public readonly ?Submission $submission,
        public readonly Territory $territory,
        public readonly Team $team,
    ) {
        $context = $this->submission !== null
            ? "; submission #{$this->submission->id} cannot be approved."
            : '; cannot create submission.';

        parent::__construct(
            "Territory #{$territory->id} is already held by team #{$team->id}{$context}",
        );
    }
}

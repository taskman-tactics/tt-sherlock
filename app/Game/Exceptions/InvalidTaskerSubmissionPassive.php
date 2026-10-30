<?php

namespace App\Game\Exceptions;

use App\Enums\TaskTier;
use RuntimeException;

class InvalidTaskerSubmissionPassive extends RuntimeException {
    public function __construct(
        public readonly TaskTier $tier,
    ) {
        parent::__construct(
            "Task tier {$tier->value} requires the Passive checkbox to be checked.",
        );
    }
}

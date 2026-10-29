<?php

namespace App\Game\Exceptions;

use App\Enums\SubmissionStatus;
use App\Models\Submission;
use RuntimeException;

class InvalidSubmissionStatus extends RuntimeException {
    public function __construct(
        public readonly Submission $submission,
        public readonly SubmissionStatus $expected = SubmissionStatus::Pending,
    ) {
        parent::__construct(
            "Submission #{$submission->id} must be {$expected->value}, but is {$submission->status->value}.",
        );
    }
}

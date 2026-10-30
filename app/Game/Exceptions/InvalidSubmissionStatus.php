<?php

namespace App\Game\Exceptions;

use App\Enums\SubmissionStatus;
use App\Models\Submission;
use App\Models\TaskerSubmission;
use RuntimeException;

class InvalidSubmissionStatus extends RuntimeException {
    public function __construct(
        public readonly Submission|TaskerSubmission $submission,
        public readonly SubmissionStatus $expected = SubmissionStatus::Pending,
    ) {
        $kind = $submission instanceof TaskerSubmission ? 'Tasker submission' : 'Submission';

        parent::__construct(
            "{$kind} #{$submission->id} must be {$expected->value}, but is {$submission->status->value}.",
        );
    }
}

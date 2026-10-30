<?php

namespace App\Game\Events;

use App\Models\TaskerSubmission;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskerSubmissionCreated implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public TaskerSubmission $taskerSubmission,
    ) {}
}

<?php

namespace App\Game\Events;

use App\Models\Admin;
use App\Models\TaskerSubmission;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskerSubmissionApproved implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public TaskerSubmission $taskerSubmission,
        public Admin $admin,
    ) {}
}

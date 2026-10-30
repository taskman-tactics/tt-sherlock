<?php

namespace App\Game\Events;

use App\Models\Admin;
use App\Models\Modifier;
use App\Models\Submission;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SubmissionUpdated implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Submission $submission,
        public Modifier $modifier,
        public Admin $admin,
    ) {}
}

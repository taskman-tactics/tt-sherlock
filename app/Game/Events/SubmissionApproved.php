<?php

namespace App\Game\Events;

use App\Game\Combat\AttackSimulation;
use App\Models\Admin;
use App\Models\Submission;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SubmissionApproved implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Submission $submission,
        public Admin $admin,
        public AttackSimulation $attack,
    ) {}
}

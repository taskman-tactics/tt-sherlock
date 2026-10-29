<?php

namespace App\Game\Events;

use App\Game\Combat\AttackSimulation;
use App\Models\Submission;
use App\Models\Territory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AttackFailed implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Territory $territory,
        public Submission $submission,
        public AttackSimulation $attack,
        public int $defenceBefore,
        public int $defenceReducedBy,
        public int $defenceAfter,
    ) {}
}

<?php

namespace App\Game\Events;

use App\Game\Combat\AttackSimulation;
use App\Models\Submission;
use App\Models\Team;
use App\Models\Territory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Emitted after a successful Capture.
 *
 * Future: a listener should auto-reject all pending Submissions from the
 * capturing Team for this Territory.
 */
class TerritoryCaptured implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Territory $territory,
        public Team $team,
        public Submission $submission,
        public AttackSimulation $attack,
        public int $defenceBefore,
    ) {}
}

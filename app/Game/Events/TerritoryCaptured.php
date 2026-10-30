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
 */
class TerritoryCaptured implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Territory $territory,
        public Team $team,
        public Submission $submission,
        public AttackSimulation $attack,
        public int $defenceBefore,
        public int $pointsAwarded,
        public ?Team $previousTeam = null,
    ) {}
}

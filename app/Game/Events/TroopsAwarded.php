<?php

namespace App\Game\Events;

use App\Models\Player;
use App\Models\Team;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Emitted after Troops are awarded to a Team for an approved Tasker Submission.
 */
class TroopsAwarded implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Team $team,
        public Player $player,
        public string $taskName,
        public int $amount,
        public int $newTotal,
    ) {}
}

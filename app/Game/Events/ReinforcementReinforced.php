<?php

namespace App\Game\Events;

use App\Models\Reinforcement;
use App\Models\Territory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Emitted after a Dispatched Reinforcement arrives and raises Territory Defence.
 */
class ReinforcementReinforced implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Reinforcement $reinforcement,
        public Territory $territory,
        public int $newDefence,
    ) {}
}

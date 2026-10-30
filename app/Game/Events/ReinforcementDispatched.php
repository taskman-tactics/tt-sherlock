<?php

namespace App\Game\Events;

use App\Models\Reinforcement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Emitted after a Reinforcement is created in the Dispatched status.
 */
class ReinforcementDispatched implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Reinforcement $reinforcement,
    ) {}
}

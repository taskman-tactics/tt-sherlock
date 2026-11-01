<?php

namespace App\Game\Events;

use App\Models\Territory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Emitted after Desertion reduces a held Territory's Defence at a Reinforcement threshold.
 */
class TroopsDeserted implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Territory $territory,
        public Carbon $threshold,
        public int $defenceBefore,
        public int $defenceAfter,
    ) {}
}

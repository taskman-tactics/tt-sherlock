<?php

namespace App\Game\Events;

use App\Enums\TroopsAwardReason;
use App\Models\Admin;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Emitted after Troops are awarded to a Team.
 */
class TroopsAwarded implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Team $team,
        public ?Player $player,
        public ?string $taskName,
        public int $amount,
        public int $newTotal,
        public TroopsAwardReason $reason,
        public ?Admin $awardedBy,
        public ?string $notes = null,
    ) {}
}

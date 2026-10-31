<?php

namespace App\Game\Events;

use App\Enums\PointsAwardReason;
use App\Models\Admin;
use App\Models\Team;
use App\Models\Territory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Emitted after Points are awarded to a Team.
 */
class PointsAwarded implements ShouldDispatchAfterCommit {
    use Dispatchable, SerializesModels;

    public function __construct(
        public Team $team,
        public int $points,
        public ?Territory $territory,
        public ?int $captureNumber,
        public PointsAwardReason $reason,
        public int $newTotal,
        public ?Admin $awardedBy,
        public ?string $notes = null,
    ) {}
}

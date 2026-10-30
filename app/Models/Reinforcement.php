<?php

namespace App\Models;

use App\Enums\ReinforcementStatus;
use Database\Factories\ReinforcementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reinforcement extends Model {
    /** @use HasFactory<ReinforcementFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'status' => ReinforcementStatus::class,
            'size' => 'integer',
            'troops' => 'integer',
            'arrives_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<Territory, $this>
     */
    public function territory(): BelongsTo {
        return $this->belongsTo(Territory::class);
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function dispatchedBy(): BelongsTo {
        return $this->belongsTo(Player::class, 'dispatched_by');
    }
}

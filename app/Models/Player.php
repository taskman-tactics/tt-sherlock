<?php

namespace App\Models;

use App\Enums\PlayerRank;
use App\Enums\PlayerType;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Player extends Model {
    /** @use HasFactory<PlayerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'type' => PlayerType::class,
            'rank' => PlayerRank::class,
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function submissions(): HasMany {
        return $this->hasMany(Submission::class, 'submitted_by');
    }

    /**
     * @return HasMany<TaskerSubmission, $this>
     */
    public function taskerSubmissions(): HasMany {
        return $this->hasMany(TaskerSubmission::class, 'submitted_by');
    }

    /**
     * @return HasMany<Reinforcement, $this>
     */
    public function reinforcements(): HasMany {
        return $this->hasMany(Reinforcement::class, 'dispatched_by');
    }

    /**
     * @return HasMany<BankScreenshot, $this>
     */
    public function bankScreenshots(): HasMany {
        return $this->hasMany(BankScreenshot::class);
    }
}

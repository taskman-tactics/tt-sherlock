<?php

namespace App\Models;

use App\Enums\PlayerRank;
use App\Enums\PlayerType;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Team extends Model {
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    /**
     * @return Attribute<?string, never>
     */
    protected function iconPublicUrl(): Attribute {
        return Attribute::make(
            get: fn (): ?string => $this->icon_url ? url(Storage::disk('public')->url($this->icon_url)) : null,
        );
    }

    /**
     * @return Attribute<?string, never>
     */
    protected function avatarPublicUrl(): Attribute {
        return Attribute::make(
            get: fn (): ?string => $this->avatar_url ? url(Storage::disk('public')->url($this->avatar_url)) : null,
        );
    }

    /**
     * @return HasMany<Player, $this>
     */
    public function players(): HasMany {
        return $this->hasMany(Player::class);
    }

    /**
     * @return HasOne<Player, $this>
     */
    public function captain(): HasOne {
        return $this->hasOne(Player::class)
            ->where('rank', PlayerRank::Captain);
    }

    /**
     * @return HasOne<Player, $this>
     */
    public function lieutenant(): HasOne {
        return $this->hasOne(Player::class)
            ->where('rank', PlayerRank::Lieutenant);
    }

    /**
     * @return HasMany<Player, $this>
     */
    public function soldiers(): HasMany {
        return $this->players()
            ->where('rank', PlayerRank::Soldier);
    }

    /**
     * @return HasMany<Player, $this>
     */
    public function taskers(): HasMany {
        return $this->players()
            ->where('type', PlayerType::Tasker);
    }

    /**
     * @return HasMany<Player, $this>
     */
    public function contestants(): HasMany {
        return $this->players()
            ->where('type', PlayerType::Contestant);
    }

    /**
     * @return HasMany<Territory, $this>
     */
    public function heldTerritories(): HasMany {
        return $this->hasMany(Territory::class, 'captured_by_team_id');
    }

    /**
     * @return HasMany<Capture, $this>
     */
    public function captures(): HasMany {
        return $this->hasMany(Capture::class);
    }

    /**
     * @return HasMany<Reinforcement, $this>
     */
    public function reinforcements(): HasMany {
        return $this->hasMany(Reinforcement::class);
    }

    /**
     * @return HasManyThrough<BankScreenshot, Player, $this>
     */
    public function bankScreenshots(): HasManyThrough {
        return $this->hasManyThrough(BankScreenshot::class, Player::class);
    }
}

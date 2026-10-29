<?php

namespace App\Models;

use Database\Factories\TerritoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Territory extends Model {
    /** @use HasFactory<TerritoryFactory> */
    use HasFactory;

    protected static function booted(): void {
        static::creating(function (Territory $territory): void {
            if (blank($territory->slug) && filled($territory->name)) {
                $territory->slug = Str::slug($territory->name);
            }

            if ($territory->current_hitpoints === null) {
                $territory->current_hitpoints = $territory->base_hitpoints;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'captured_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Region, $this>
     */
    public function region(): BelongsTo {
        return $this->belongsTo(Region::class);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function capturedBy(): BelongsTo {
        return $this->belongsTo(Team::class, 'captured_by_team_id');
    }

    /**
     * @return HasMany<Activity, $this>
     */
    public function activities(): HasMany {
        return $this->hasMany(Activity::class);
    }

    /**
     * Territories that share a border with this one.
     *
     * Adjacency is stored in both directions so either side can query
     * neighbors with a normal belongs-to-many relationship.
     *
     * @return BelongsToMany<Territory, $this>
     */
    public function adjacentTerritories(): BelongsToMany {
        return $this->belongsToMany(
            Territory::class,
            'territory_adjacencies',
            'territory_id',
            'adjacent_territory_id',
        )->withTimestamps();
    }
}

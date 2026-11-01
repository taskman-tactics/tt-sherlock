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
            'last_awarded_points_at' => 'datetime',
            'last_reinforcement_tick_processed_at' => 'datetime',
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

    /**
     * Attach an adjacency in both directions.
     */
    public function attachAdjacent(Territory|int $territory): void {
        $adjacentId = $this->normalizeAdjacentId($territory);

        if ($adjacentId === null) {
            return;
        }

        $this->adjacentTerritories()->syncWithoutDetaching([$adjacentId]);
        static::query()->find($adjacentId)?->adjacentTerritories()->syncWithoutDetaching([(int) $this->getKey()]);
    }

    /**
     * Detach an adjacency in both directions.
     */
    public function detachAdjacent(Territory|int $territory): void {
        $adjacentId = $this->normalizeAdjacentId($territory);

        if ($adjacentId === null) {
            return;
        }

        $this->adjacentTerritories()->detach($adjacentId);
        static::query()->find($adjacentId)?->adjacentTerritories()->detach($this->getKey());
    }

    /**
     * Replace this territory's adjacencies, keeping the reverse links in sync.
     *
     * @param  list<int|string>|array<int, int|string>  $adjacentIds
     */
    public function syncAdjacentTerritories(array $adjacentIds): void {
        $desired = collect($adjacentIds)
            ->map(fn (int|string $id): int => (int) $id)
            ->unique()
            ->reject(fn (int $id): bool => $id === (int) $this->getKey())
            ->values()
            ->all();

        $previous = $this->adjacentTerritories()
            ->pluck('territories.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $this->adjacentTerritories()->sync($desired);

        foreach (array_diff($previous, $desired) as $detachedId) {
            static::query()->find($detachedId)?->adjacentTerritories()->detach($this->getKey());
        }

        foreach (array_diff($desired, $previous) as $attachedId) {
            static::query()->find($attachedId)?->adjacentTerritories()->syncWithoutDetaching([(int) $this->getKey()]);
        }
    }

    private function normalizeAdjacentId(Territory|int $territory): ?int {
        $adjacentId = $territory instanceof Territory
            ? (int) $territory->getKey()
            : (int) $territory;

        if ($adjacentId === (int) $this->getKey()) {
            return null;
        }

        return $adjacentId;
    }
}

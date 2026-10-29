<?php

namespace App\Models;

use App\Enums\DropTable;
use App\Enums\TaskStrategy;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model {
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'drop_table' => DropTable::class,
            'strategy' => TaskStrategy::class,
        ];
    }

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function activity(): BelongsTo {
        return $this->belongsTo(Activity::class);
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function submissions(): HasMany {
        return $this->hasMany(Submission::class);
    }

    /**
     * @return Attribute<float, never>
     */
    protected function dropRate(): Attribute {
        return Attribute::make(
            get: function (): float {
                if ($this->drop_rate_denominator == 0) {
                    return 0.0;
                }

                return $this->drop_rate_numerator / $this->drop_rate_denominator;
            },
        );
    }
}

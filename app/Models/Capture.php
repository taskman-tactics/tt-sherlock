<?php

namespace App\Models;

use Database\Factories\CaptureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Capture extends Model {
    /** @use HasFactory<CaptureFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'points_awarded' => 'integer',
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
     * @return BelongsTo<Submission, $this>
     */
    public function submission(): BelongsTo {
        return $this->belongsTo(Submission::class);
    }
}

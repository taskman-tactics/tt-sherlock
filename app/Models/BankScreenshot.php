<?php

namespace App\Models;

use Database\Factories\BankScreenshotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankScreenshot extends Model {
    /** @use HasFactory<BankScreenshotFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<BankScreenshotType, $this>
     */
    public function type(): BelongsTo {
        return $this->belongsTo(BankScreenshotType::class, 'type_id');
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo {
        return $this->belongsTo(Player::class);
    }
}

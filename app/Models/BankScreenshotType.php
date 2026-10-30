<?php

namespace App\Models;

use Database\Factories\BankScreenshotTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankScreenshotType extends Model {
    /** @use HasFactory<BankScreenshotTypeFactory> */
    use HasFactory;

    /**
     * @return HasMany<BankScreenshot, $this>
     */
    public function bankScreenshots(): HasMany {
        return $this->hasMany(BankScreenshot::class, 'type_id');
    }
}

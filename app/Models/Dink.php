<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\DinkStatus;
use App\Enums\DinkType;
use Database\Factories\DinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Dink extends Model {
    /** @use HasFactory<DinkFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'status' => DinkStatus::class,
            'extra' => 'array',
            'type' => DinkType::class,
            'account_type' => AccountType::class,
            'embeds' => 'array',
            'seasonal_world' => 'boolean',
        ];
    }
}

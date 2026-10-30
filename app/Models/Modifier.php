<?php

namespace App\Models;

use Database\Factories\ModifierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Modifier extends Model {
    /** @use HasFactory<ModifierFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<Submission, $this>
     */
    public function submissions(): BelongsToMany {
        return $this->belongsToMany(Submission::class)
            ->withPivot('id')
            ->withTimestamps();
    }
}

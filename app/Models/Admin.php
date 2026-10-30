<?php

namespace App\Models;

use Database\Factories\AdminFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Admin extends Model {
    /** @use HasFactory<AdminFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function approvedSubmissions(): HasMany {
        return $this->hasMany(Submission::class, 'approved_by');
    }

    /**
     * @return HasMany<TaskerSubmission, $this>
     */
    public function approvedTaskerSubmissions(): HasMany {
        return $this->hasMany(TaskerSubmission::class, 'approved_by');
    }

    public function initials(): string {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}

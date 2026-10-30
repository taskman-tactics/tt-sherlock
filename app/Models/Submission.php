<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Submission extends Model {
    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'status' => SubmissionStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function submittedBy(): BelongsTo {
        return $this->belongsTo(Player::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function approvedBy(): BelongsTo {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    /**
     * @return BelongsToMany<Modifier, $this>
     */
    public function modifiers(): BelongsToMany {
        return $this->belongsToMany(Modifier::class)
            ->withPivot('id')
            ->withTimestamps();
    }

    /**
     * @return HasOne<Capture, $this>
     */
    public function capture(): HasOne {
        return $this->hasOne(Capture::class);
    }
}

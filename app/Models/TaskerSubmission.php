<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use App\Enums\TaskTier;
use Database\Factories\TaskerSubmissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskerSubmission extends Model {
    /** @use HasFactory<TaskerSubmissionFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'is_passive' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'status' => SubmissionStatus::class,
            'tier' => TaskTier::class,
            'is_passive' => 'boolean',
            'approved_at' => 'datetime',
        ];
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
}

<?php

namespace App\Enums;

enum SubmissionStatus: string {
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Failed = 'failed';

    public function getEmoji(): string {
        return match ($this) {
            self::Pending => '🟡',
            self::Approved => '✅',
            self::Rejected => '❌',
            self::Failed => '⚠️',
        };
    }
}

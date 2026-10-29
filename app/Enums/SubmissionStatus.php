<?php

namespace App\Enums;

enum SubmissionStatus: string {
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function getEmoji(): string {
        return match ($this) {
            self::Pending => '🟡',
            self::Approved => '✅',
            self::Rejected => '❌',
        };
    }
}

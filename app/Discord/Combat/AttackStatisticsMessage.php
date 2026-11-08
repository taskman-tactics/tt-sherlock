<?php

namespace App\Discord\Combat;

use App\Game\Combat\AttackStatistics;
use Laracord\Discord\Message;

class AttackStatisticsMessage {
    public static function apply(
        Message $message,
        AttackStatistics $stats,
        string $territoryName,
        string $taskName,
    ): Message {
        return $message
            ->title('Attack Statistics')
            ->content("Expected results when attacking {$territoryName} with {$taskName}")
            ->field('Avg. Damage', number_format($stats->averageRoll, 2, '.', ''))
            ->field('Capture', self::percent($stats->captureChance))
            ->field('Chip Damage', self::chipDamage($stats))
            ->footerText('Based on all '.number_format($stats->permutations).' possible permutations');
    }

    private static function chipDamage(AttackStatistics $stats): string {
        if ($stats->averageChipOnFailure === null) {
            return 'N/A';
        }

        return number_format($stats->averageChipOnFailure, 2, '.', '');
    }

    private static function percent(float $fraction): string {
        return number_format($fraction * 100, 2, '.', '').'%';
    }
}

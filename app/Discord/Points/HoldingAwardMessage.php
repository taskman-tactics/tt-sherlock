<?php

namespace App\Discord\Points;

class HoldingAwardMessage {
    public static function territoryChannel(
        string $teamRoleId,
        string $territoryName,
        int $points,
    ): string {
        if ($points >= 3) {
            return "<@&{$teamRoleId}> earned +{$points} points for holding {$territoryName} (Region control bonus).";
        }

        return "<@&{$teamRoleId}> earned +{$points} point for holding {$territoryName}.";
    }
}

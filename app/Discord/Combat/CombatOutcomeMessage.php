<?php

namespace App\Discord\Combat;

use App\Game\Combat\AttackSimulation;

class CombatOutcomeMessage {
    public static function attackFailedReviewThread(
        AttackSimulation $attack,
        int $defenceBefore,
        int $defenceReducedBy,
        int $defenceAfter,
    ): string {
        $defenceLine = $defenceReducedBy === 0
            ? "Defence was not reduced (still {$defenceAfter})."
            : "Defence weakened by {$defenceReducedBy} (now {$defenceAfter}).";

        return "Attack failed to capture. Roll: {$attack->actualTotal} (needed {$defenceBefore}). {$defenceLine}";
    }

    public static function attackFailedTerritoryChannel(
        string $teamRoleId,
        int $roll,
        int $defenceReducedBy,
        int $defenceAfter,
    ): string {
        $defenceReducedMessage = $defenceReducedBy === 0
            ? 'defence was not reduced'
            : "defence weakened by {$defenceReducedBy} (now {$defenceAfter})";

        return "<@&{$teamRoleId}>'s attack failed to capture with a roll of {$roll}; {$defenceReducedMessage}";
    }

    public static function territoryCapturedReviewThread(
        AttackSimulation $attack,
        int $defenceBefore,
    ): string {
        return "Capture succeeded! Roll: {$attack->actualTotal} vs Defence {$defenceBefore}.";
    }

    public static function territoryCapturedTerritoryChannel(
        string $teamRoleId,
        string $territoryName,
        int $pointsAwarded,
        ?string $previousTeamRoleId = null,
    ): string {
        $from = $previousTeamRoleId !== null
            ? " from <@&{$previousTeamRoleId}>"
            : '';

        return "<@&{$teamRoleId}> has captured {$territoryName}{$from}!";
        return "<@&{$teamRoleId}> has captured {$territoryName}{$from}! (+{$pointsAwarded} points)";
    }
}

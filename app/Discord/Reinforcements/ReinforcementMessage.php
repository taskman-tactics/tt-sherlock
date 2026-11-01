<?php

namespace App\Discord\Reinforcements;

use Illuminate\Support\Carbon;

class ReinforcementMessage {
    public static function dispatched(
        string $playerDiscordId,
        string $teamRoleId,
        int $reinforcementSize,
        string $territoryName,
        Carbon $arrivesAt,
    ): string {
        $arrival = self::arrivalPhrase($arrivesAt);

        return "<@{$playerDiscordId}>, of the <@&{$teamRoleId}>, has sent reinforcements to defend {$territoryName}. Those troops will arrive {$arrival}.";
    }

    public static function arrivalPhrase(Carbon $arrivesAt): string {
        if ($arrivesAt->lessThanOrEqualTo(now())) {
            return 'immediately';
        }

        return '<t:'.$arrivesAt->getTimestamp().':R>';
    }

    public static function reinforced(
        int $size,
        string $territoryName,
        int $newDefence,
    ): string {
        return "{$size} reinforcements arrived in {$territoryName}, raising its defence to {$newDefence}.";
    }

    public static function returned(
        int $size,
        string $territoryName,
        string $teamRoleId,
    ): string {
        return "{$size} <@&{$teamRoleId}>'s reinforcements arrived in {$territoryName}, but since it changed ownership, they returned to their home base. Troops refunded.";
    }
}

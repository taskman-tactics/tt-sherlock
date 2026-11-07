<?php

namespace App\Game\Listeners;

use App\Discord\Points\HoldingAwardMessage;
use App\Enums\PointsAwardReason;
use App\Game\Events\PointsAwarded;

class AnnounceOnPointsAwarded {
    use PostsDiscordAnnouncements;

    public function handle(PointsAwarded $event): void {
        if ($event->reason !== PointsAwardReason::TerritoryHeld || $event->territory === null) {
            return;
        }

        return;

        $this->postToTerritoryChannel(
            $event->territory,
            HoldingAwardMessage::territoryChannel(
                $event->team->discord_role_id,
                $event->territory->name,
                $event->points,
            ),
        );
    }
}

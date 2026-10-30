<?php

namespace App\Game\Listeners;

use App\Discord\Combat\CombatOutcomeMessage;
use App\Game\Events\TerritoryCaptured;

class AnnounceOnTerritoryCaptured {
    use PostsDiscordAnnouncements;

    public function handle(TerritoryCaptured $event): void {
        $this->postToReviewThread(
            $event->submission,
            CombatOutcomeMessage::territoryCapturedReviewThread(
                $event->attack,
                $event->defenceBefore,
            ),
        );

        $this->postToTerritoryChannel(
            $event->territory,
            CombatOutcomeMessage::territoryCapturedTerritoryChannel(
                $event->team->discord_role_id,
                $event->territory->name,
                $event->pointsAwarded,
            ),
        );
    }
}

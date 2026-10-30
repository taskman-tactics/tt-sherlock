<?php

namespace App\Game\Listeners;

use App\Discord\Combat\CombatOutcomeMessage;
use App\Game\Events\TerritoryCaptured;
use Discord\Parts\Channel\Message\AllowedMentions;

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

        $previousTeamRoleId = $event->previousTeam?->discord_role_id;

        $allowedMentions = AllowedMentions::none()
            ->addRole($event->team->discord_role_id);

        if ($previousTeamRoleId !== null) {
            $allowedMentions->addRole($previousTeamRoleId);
        }

        $this->postToTerritoryChannel(
            $event->territory,
            CombatOutcomeMessage::territoryCapturedTerritoryChannel(
                $event->team->discord_role_id,
                $event->territory->name,
                $event->pointsAwarded,
                $previousTeamRoleId,
            ),
            $allowedMentions,
        );
    }
}

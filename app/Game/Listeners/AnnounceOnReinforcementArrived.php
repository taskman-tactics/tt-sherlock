<?php

namespace App\Game\Listeners;

use App\Discord\Reinforcements\ReinforcementMessage;
use App\Game\Events\ReinforcementReinforced;
use App\Game\Events\ReinforcementReturned;

class AnnounceOnReinforcementArrived {
    use PostsDiscordAnnouncements;

    public function handle(ReinforcementReinforced|ReinforcementReturned $event): void {
        $reinforcement = $event->reinforcement;
        $territory = $event->territory;

        if ($event instanceof ReinforcementReturned) {
            $teamRoleId = $event->team->discord_role_id;

            if ($teamRoleId === null) {
                $this->logger()->error(
                    "Cannot announce reinforcement #{$reinforcement->id} return: team role id is missing.",
                );

                return;
            }

            $this->postToTerritoryChannel(
                $territory,
                ReinforcementMessage::returned(
                    size: (int) $reinforcement->size,
                    territoryName: $territory->name,
                    teamRoleId: $teamRoleId,
                ),
            );

            return;
        }

        $this->postToTerritoryChannel(
            $territory,
            ReinforcementMessage::reinforced(
                size: (int) $reinforcement->size,
                territoryName: $territory->name,
                newDefence: $event->newDefence,
            ),
        );
    }
}

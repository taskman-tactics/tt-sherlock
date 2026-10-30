<?php

namespace App\Game\Listeners;

use App\Discord\Reinforcements\ReinforcementMessage;
use App\Game\Events\ReinforcementDispatched;

class AnnounceOnReinforcementDispatched {
    use PostsDiscordAnnouncements;

    public function handle(ReinforcementDispatched $event): void {
        $reinforcement = $event->reinforcement;
        $reinforcement->loadMissing(['dispatchedBy', 'team', 'territory']);

        $player = $reinforcement->dispatchedBy;
        $team = $reinforcement->team;
        $territory = $reinforcement->territory;

        if (
            $player?->discord_id === null
            || $team?->discord_role_id === null
            || $territory === null
            || $reinforcement->arrives_at === null
        ) {
            $this->logger()->error(
                "Cannot announce reinforcement #{$reinforcement->id} dispatch: missing player, team, territory, or arrives_at.",
            );

            return;
        }

        $this->postToTerritoryChannel(
            $territory,
            ReinforcementMessage::dispatched(
                playerDiscordId: $player->discord_id,
                teamRoleId: $team->discord_role_id,
                reinforcementSize: (int) $reinforcement->size,
                territoryName: $territory->name,
                arrivesAt: $reinforcement->arrives_at,
            ),
        );
    }
}

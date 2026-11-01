<?php

namespace App\Game\Listeners;

use App\Discord\Reinforcements\DesertionMessage;
use App\Game\Events\TroopsDeserted;

class AnnounceOnTroopsDeserted {
    use PostsDiscordAnnouncements;

    public function handle(TroopsDeserted $event): void {
        $this->postToTerritoryChannel(
            $event->territory,
            DesertionMessage::deserted(
                territoryName: $event->territory->name,
                newDefence: $event->defenceAfter,
            ),
        );
    }
}

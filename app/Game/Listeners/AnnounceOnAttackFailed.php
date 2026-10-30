<?php

namespace App\Game\Listeners;

use App\Discord\Combat\CombatOutcomeMessage;
use App\Game\Events\AttackFailed;

class AnnounceOnAttackFailed {
    use PostsDiscordAnnouncements;

    public function handle(AttackFailed $event): void {
        $event->submission->loadMissing(['submittedBy.team']);

        $teamRoleId = $event->submission->submittedBy->team->discord_role_id;

        $this->postToReviewThread(
            $event->submission,
            CombatOutcomeMessage::attackFailedReviewThread(
                $event->attack,
                $event->defenceBefore,
                $event->defenceReducedBy,
                $event->defenceAfter,
            ),
        );

        $this->postToTerritoryChannel(
            $event->territory,
            CombatOutcomeMessage::attackFailedTerritoryChannel(
                $teamRoleId,
                $event->attack->actualTotal,
                $event->defenceReducedBy,
                $event->defenceAfter,
            ),
        );
    }
}

<?php

namespace App\SlashCommands\Concerns;

use App\Enums\Discord\KnownRole;
use App\Game\GameCoordinator;
use App\Models\Admin;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Interactions\Interaction;
use Discord\Parts\User\Member;
use React\Promise\PromiseInterface;

trait InteractsWithAdminGate {
    protected GameCoordinator $coordinator;

    protected function coordinator(): GameCoordinator {
        if (isset($this->coordinator)) {
            return $this->coordinator;
        }

        return $this->coordinator = app(GameCoordinator::class);
    }

    protected function adminFor(Interaction $interaction): ?Admin {
        if (! $this->memberHasAdminRole($interaction->member)) {
            return null;
        }

        return Admin::where('discord_user_id', $interaction->user->id)->first();
    }

    protected function adminGateMessage(Interaction $interaction, string $deniedMessage): ?string {
        if (! $this->memberHasAdminRole($interaction->member)) {
            return $deniedMessage;
        }

        if ($this->adminFor($interaction) === null) {
            return 'Your admin account is not synced yet. Try again in a minute.';
        }

        return null;
    }

    protected function memberHasAdminRole(?Member $member): bool {
        $adminRoleId = KnownRole::Admin->getId();
        if ($adminRoleId === null || $member === null) {
            return false;
        }

        return $member->roles->has($adminRoleId);
    }

    protected function ephemeral(Interaction $interaction, string $content): PromiseInterface {
        return $this->message()->body($content)->reply($interaction, ephemeral: true);
    }

    protected function updateEphemeral(Interaction $interaction, string $content): PromiseInterface {
        return $interaction->updateOriginalResponse(
            MessageBuilder::new()->setContent($content),
        );
    }
}

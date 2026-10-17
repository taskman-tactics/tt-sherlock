<?php

namespace App\Events;

use App\Enums\Discord\KnownServer;
use App\Services\PlayerSync;
use Discord\Discord;
use Discord\Parts\User\Member;
use Discord\WebSockets\Event as WebSocketEvent;
use Laracord\Events\Event;

class PlayerRoleWatch extends Event {
    protected $handler = WebSocketEvent::GUILD_MEMBER_UPDATE;

    public function handle(Member $member, Discord $discord, ?Member $oldMember = null): void {
        $guildId = KnownServer::TaskmanTactics->getId();

        if ($guildId === null || $member->guild_id !== $guildId) {
            return;
        }

        $hadTeamRole = $oldMember !== null && PlayerSync::memberHasAnyTeamRole($oldMember);
        $hasTeamRole = PlayerSync::memberHasAnyTeamRole($member);

        if ($hasTeamRole) {
            PlayerSync::upsertFromMember($member);

            return;
        }

        if ($hadTeamRole) {
            PlayerSync::revokeByDiscordId($member->id);
        }
    }
}

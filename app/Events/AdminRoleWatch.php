<?php

namespace App\Events;

use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownServer;
use App\Services\AdminSync;
use Discord\Discord;
use Discord\Parts\User\Member;
use Discord\WebSockets\Event as WebSocketEvent;
use Laracord\Events\Event;

class AdminRoleWatch extends Event {
    protected $handler = WebSocketEvent::GUILD_MEMBER_UPDATE;

    public function handle(Member $member, Discord $discord, ?Member $oldMember = null): void {
        $guildId = KnownServer::TaskmanTactics->getId();
        $adminRoleId = KnownRole::Admin->getId();

        if ($guildId === null || $adminRoleId === null || $member->guild_id !== $guildId) {
            return;
        }

        $hadRole = $oldMember !== null && AdminSync::memberHasRole($oldMember, $adminRoleId);
        $hasRole = AdminSync::memberHasRole($member, $adminRoleId);

        if ($hasRole) {
            AdminSync::upsertFromMember($member);

            return;
        }

        if ($hadRole) {
            AdminSync::revokeByDiscordUserId($member->id);
        }
    }
}

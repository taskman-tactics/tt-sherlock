<?php

namespace App\Events;

use App\Enums\Discord\KnownServer;
use App\Services\AdminSync;
use Discord\Discord;
use Discord\Parts\User\Member;
use Discord\WebSockets\Event as WebSocketEvent;
use Laracord\Events\Event;

class AdminMemberRemoveWatch extends Event {
    protected $handler = WebSocketEvent::GUILD_MEMBER_REMOVE;

    public function handle(Member $member, Discord $discord): void {
        $guildId = KnownServer::TaskmanTactics->getId();

        if ($guildId === null || $member->guild_id !== $guildId) {
            return;
        }

        AdminSync::revokeByDiscordUserId($member->id);
    }
}

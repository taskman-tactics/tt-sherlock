<?php

namespace App\Events;

use App\Enums\Discord\KnownServer;
use App\Services\TeamSync;
use Discord\Discord;
use Discord\Parts\Guild\Role;
use Discord\WebSockets\Event as WebSocketEvent;
use Laracord\Events\Event;

class TeamRoleWatch extends Event {
    protected $handler = WebSocketEvent::GUILD_ROLE_UPDATE;

    public function handle(Role $role, Discord $discord, ?Role $oldRole = null): void {
        $guildId = KnownServer::TaskmanTactics->getId();

        if ($guildId === null || $role->guild_id !== $guildId) {
            return;
        }

        if (! TeamSync::isTrackedRoleId($role->id)) {
            return;
        }

        TeamSync::upsertFromRole($role);
    }
}

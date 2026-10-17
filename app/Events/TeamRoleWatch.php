<?php

namespace App\Events;

use App\Enums\Discord\DiscordRole;
use App\Enums\Discord\DiscordServer;
use App\Services\TeamSync;
use Discord\Discord;
use Discord\Parts\Guild\Role\Role;
use Discord\WebSockets\Event as Events;
use Laracord\Events\Event;
use Laracord\Laracord;

class TeamRoleWatch extends Event
{
    /**
     * The event handler.
     *
     * @var string
     */
    protected $handler = Events::GUILD_ROLE_UPDATE;

    /**
     * Create a new event instance.
     */
    public function __construct(Laracord $bot)
    {
        parent::__construct($bot);

        if (! $this->isEnabled()) {
            $roles = implode(', ', array_map(fn (DiscordRole $role) => $role->value, DiscordRole::teams()));

            $this->console()->warn(
                'Team role watch is disabled. Configure known server '.DiscordServer::TaskmanTactics->value
                .' and team roles: '.$roles.'.'
            );
        }
    }

    /**
     * Determine if the event is enabled.
     */
    public function isEnabled(): bool
    {
        if (! parent::isEnabled() || DiscordServer::TaskmanTactics->getId() === null) {
            return false;
        }

        foreach (DiscordRole::teams() as $role) {
            if ($role->getId() === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Handle the event.
     */
    public function handle(Role $role, Discord $discord, ?Role $oldRole = null): void
    {
        $guildId = DiscordServer::TaskmanTactics->getId();

        if ($guildId === null || $role->guild_id !== $guildId) {
            return;
        }

        if (! TeamSync::isTrackedRoleId($role->id)) {
            return;
        }

        TeamSync::upsertFromRole($role);
    }
}

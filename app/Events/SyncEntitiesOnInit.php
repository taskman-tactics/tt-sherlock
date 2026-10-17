<?php

namespace App\Events;

use App\Enums\Discord\DiscordRole;
use App\Enums\Discord\DiscordServer;
use App\Services\AdminSync;
use App\Services\PlayerSync;
use App\Services\TeamSync;
use Discord\Discord;
use Laracord\Events\Event;
use Laracord\Laracord;

class SyncEntitiesOnInit extends Event
{
    protected $handler = 'init';

    public function __construct(Laracord $bot)
    {
        parent::__construct($bot);

        if (! $this->isEnabled()) {
            $this->console()->warn(
                'Discord sync is disabled. Configure known server '.DiscordServer::TaskmanTactics->value.'.'
            );

            return;
        }

        if (! $this->canSyncTeams()) {
            $this->console()->warn(
                'Team sync is disabled. Configure team roles: '.$this->roleList(DiscordRole::teams()).'.'
            );
        } elseif (! $this->canSyncPlayers()) {
            $this->console()->warn(
                'Player sync is disabled. Configure player type roles: '
                .DiscordRole::Tasker->value.', '.DiscordRole::Contestant->value.'.'
            );
        }

        if (! $this->canSyncAdmins()) {
            $this->console()->warn(
                'Admin sync is disabled. Configure known role '.DiscordRole::Admin->value.'.'
            );
        }
    }

    public function isEnabled(): bool
    {
        return parent::isEnabled()
            && DiscordServer::TaskmanTactics->getId() !== null;
    }

    /**
     * Laracord only calls register() from inside DiscordPHP's `init` callback, so we
     * run the sync immediately rather than listening for `init` again (that emit has
     * already started and late listeners never fire).
     */
    public function register(): self
    {
        $this->handle($this->discord());

        return $this;
    }

    /**
     * Handle the event.
     *
     * Order matters: teams must exist before players can be linked to them.
     */
    public function handle(Discord $discord): void
    {
        if ($this->canSyncTeams()) {
            TeamSync::syncGuild($discord);
            $this->console()->log('Synced Discord teams for '.DiscordServer::TaskmanTactics->value.'.');
        }

        if ($this->canSyncPlayers()) {
            PlayerSync::syncGuild($discord);
            $this->console()->log('Synced Discord players for '.DiscordServer::TaskmanTactics->value.'.');
        }

        if ($this->canSyncAdmins()) {
            AdminSync::syncGuild($discord);
            $this->console()->log('Synced Discord admins for '.DiscordServer::TaskmanTactics->value.'.');
        }
    }

    protected function canSyncTeams(): bool
    {
        return PlayerSync::teamRolesConfigured();
    }

    protected function canSyncPlayers(): bool
    {
        return PlayerSync::isConfigured();
    }

    protected function canSyncAdmins(): bool
    {
        return DiscordRole::Admin->getId() !== null;
    }

    /**
     * @param  list<DiscordRole>  $roles
     */
    protected function roleList(array $roles): string
    {
        return implode(', ', array_map(fn (DiscordRole $role) => $role->value, $roles));
    }
}

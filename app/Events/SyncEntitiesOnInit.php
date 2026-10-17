<?php

namespace App\Events;

use App\Enums\Discord\KnownServer;
use App\Services\AdminSync;
use App\Services\PlayerSync;
use App\Services\TeamSync;
use Discord\Discord;
use Laracord\Events\Event;

class SyncEntitiesOnInit extends Event {
    protected $handler = 'init';

    /**
     * Laracord only calls register() from inside DiscordPHP's `init` callback, so we
     * run the sync immediately rather than listening for `init` again (that emit has
     * already started and late listeners never fire).
     */
    public function register(): self {
        $this->handle($this->discord());

        return $this;
    }

    public function handle(Discord $discord): void {
        TeamSync::syncGuild($discord);
        $this->console()->log('Synced Discord teams for '.KnownServer::TaskmanTactics->value.'.');

        PlayerSync::syncGuild($discord);
        $this->console()->log('Synced Discord players for '.KnownServer::TaskmanTactics->value.'.');

        AdminSync::syncGuild($discord);
        $this->console()->log('Synced Discord admins for '.KnownServer::TaskmanTactics->value.'.');
    }
}

<?php

namespace App\Events;

use App\Enums\Discord\DiscordRole;
use App\Enums\Discord\DiscordServer;
use App\Services\PlayerSync;
use Discord\Discord;
use Discord\Parts\Guild\Member\Member;
use Discord\WebSockets\Event as Events;
use Laracord\Events\Event;
use Laracord\Laracord;

class PlayerRoleWatch extends Event
{
    /**
     * The event handler.
     *
     * @var string
     */
    protected $handler = Events::GUILD_MEMBER_UPDATE;

    /**
     * Create a new event instance.
     */
    public function __construct(Laracord $bot)
    {
        parent::__construct($bot);

        if (! $this->isEnabled()) {
            $this->console()->warn(
                'Player role watch is disabled. Configure known server '.DiscordServer::TaskmanTactics->value
                .', all team roles, and player type roles '
                .DiscordRole::Tasker->value.'/'.DiscordRole::Contestant->value.'.'
            );
        }
    }

    /**
     * Determine if the event is enabled.
     */
    public function isEnabled(): bool
    {
        return parent::isEnabled()
            && DiscordServer::TaskmanTactics->getId() !== null
            && PlayerSync::isConfigured();
    }

    /**
     * Handle the event.
     */
    public function handle(Member $member, Discord $discord, ?Member $oldMember = null): void
    {
        $guildId = DiscordServer::TaskmanTactics->getId();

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

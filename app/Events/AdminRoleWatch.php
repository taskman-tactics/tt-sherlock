<?php

namespace App\Events;

use App\Enums\Discord\DiscordRole;
use App\Enums\Discord\DiscordServer;
use App\Services\AdminSync;
use Discord\Discord;
use Discord\Parts\Guild\Member\Member;
use Discord\WebSockets\Event as Events;
use Laracord\Events\Event;
use Laracord\Laracord;

class AdminRoleWatch extends Event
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
                'Admin role watch is disabled. Configure known server '.DiscordServer::TaskmanTactics->value
                .' and known role '.DiscordRole::Admin->value.'.'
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
            && DiscordRole::Admin->getId() !== null;
    }

    /**
     * Handle the event.
     */
    public function handle(Member $member, Discord $discord, ?Member $oldMember = null): void
    {
        $guildId = DiscordServer::TaskmanTactics->getId();
        $adminRoleId = DiscordRole::Admin->getId();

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

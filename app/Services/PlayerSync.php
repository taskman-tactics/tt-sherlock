<?php

namespace App\Services;

use App\Enums\Discord\DiscordChannel;
use App\Enums\Discord\DiscordRole;
use App\Enums\Discord\DiscordServer;
use App\Enums\PlayerType;
use App\Models\Player;
use App\Models\Team;
use Discord\Builders\MessageBuilder;
use Discord\Discord;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Guild\Member\Member;

class PlayerSync
{
    public static function syncGuild(Discord $discord): void
    {
        $guildId = DiscordServer::TaskmanTactics->getId();

        if ($guildId === null || ! self::isConfigured()) {
            return;
        }

        $guild = $discord->guilds->get('id', $guildId);

        if ($guild === null) {
            return;
        }

        $activeDiscordIds = [];

        foreach ($guild->members as $member) {
            if (! $member instanceof Member || ! self::memberHasAnyTeamRole($member)) {
                continue;
            }

            $player = self::upsertFromMember($member);

            if ($player !== null) {
                $activeDiscordIds[] = $member->id;
            }
        }

        $orphans = Player::query()->whereNotNull('discord_id');

        if ($activeDiscordIds !== []) {
            $orphans->whereNotIn('discord_id', $activeDiscordIds);
        }

        $orphans->each(fn (Player $player) => $player->delete());
    }

    public static function upsertFromMember(Member $member): ?Player
    {
        $team = self::teamForMember($member);

        if ($team === null) {
            return null;
        }

        $type = self::resolveType($member);

        if ($type === null) {
            $hadPlayer = Player::query()->where('discord_id', $member->id)->exists();
            self::revokeByDiscordId($member->id);
            self::warnInvalidPlayerType($member, $hadPlayer);

            return null;
        }

        $player = Player::withTrashed()->firstOrNew([
            'discord_id' => $member->id,
        ]);

        $player->team_id = $team->id;
        $player->name = self::displayName($member);
        $player->avatar_url = self::avatarUrl($member);
        $player->type = $type;

        if ($player->trashed()) {
            $player->restore();
        } else {
            $player->save();
        }

        return $player;
    }

    public static function revokeByDiscordId(string $discordId): void
    {
        Player::query()
            ->where('discord_id', $discordId)
            ->each(fn (Player $player) => $player->delete());
    }

    public static function resolveType(Member $member): ?PlayerType
    {
        $taskerRoleId = DiscordRole::Tasker->getId();
        $contestantRoleId = DiscordRole::Contestant->getId();

        if ($taskerRoleId === null || $contestantRoleId === null) {
            return null;
        }

        $hasTasker = self::memberHasRole($member, $taskerRoleId);
        $hasContestant = self::memberHasRole($member, $contestantRoleId);

        if ($hasTasker === $hasContestant) {
            return null;
        }

        return $hasTasker ? PlayerType::Tasker : PlayerType::Contestant;
    }

    public static function memberHasAnyTeamRole(Member $member): bool
    {
        foreach (DiscordRole::teams() as $role) {
            $roleId = $role->getId();

            if ($roleId !== null && self::memberHasRole($member, $roleId)) {
                return true;
            }
        }

        return false;
    }

    public static function isConfigured(): bool
    {
        return self::teamRolesConfigured() && self::playerTypeRolesConfigured();
    }

    public static function teamRolesConfigured(): bool
    {
        foreach (DiscordRole::teams() as $role) {
            if ($role->getId() === null) {
                return false;
            }
        }

        return true;
    }

    public static function playerTypeRolesConfigured(): bool
    {
        return DiscordRole::Tasker->getId() !== null
            && DiscordRole::Contestant->getId() !== null;
    }

    protected static function teamForMember(Member $member): ?Team
    {
        foreach (DiscordRole::teams() as $role) {
            $roleId = $role->getId();

            if ($roleId === null || ! self::memberHasRole($member, $roleId)) {
                continue;
            }

            $team = Team::query()->where('discord_role_id', $roleId)->first();

            if ($team !== null) {
                return $team;
            }

            $discordRole = $member->guild?->roles->get('id', $roleId);

            if ($discordRole !== null) {
                return TeamSync::upsertFromRole($discordRole);
            }
        }

        return null;
    }

    public static function memberHasRole(Member $member, string $roleId): bool
    {
        foreach ($member->roles as $id => $role) {
            if ((string) $id === $roleId) {
                return true;
            }
        }

        return false;
    }

    protected static function warnInvalidPlayerType(Member $member, bool $hadPlayer): void
    {
        $channelId = DiscordChannel::TechWarnings->getId();
        $techMasterRoleId = DiscordRole::TechMaster->getId();
        $taskerRoleId = DiscordRole::Tasker->getId();
        $contestantRoleId = DiscordRole::Contestant->getId();

        if ($channelId === null || $techMasterRoleId === null || $taskerRoleId === null || $contestantRoleId === null) {
            return;
        }

        $guild = $member->guild;
        $channel = $guild?->channels->get('id', $channelId);

        if (! $channel instanceof Channel || ! $channel->isTextBased()) {
            return;
        }

        $hasTasker = self::memberHasRole($member, $taskerRoleId);
        $hasContestant = self::memberHasRole($member, $contestantRoleId);

        $problem = match (true) {
            $hasTasker && $hasContestant => 'both the '.DiscordRole::Tasker->getMention().' and '.DiscordRole::Contestant->getMention().' roles',
            default => 'neither the '.DiscordRole::Tasker->getMention().' nor '.DiscordRole::Contestant->getMention().' role',
        };

        $content = DiscordRole::TechMaster->getMention()
            ." <@{$member->id}>"
            ." has a team role but {$problem}. Player sync was skipped"
            .($hadPlayer ? ' and their player record was soft-deleted.' : '.');

        $message = MessageBuilder::new()
            ->setContent($content)
            ->setAllowedMentions(
                AllowedMentions::none()->addRole($techMasterRoleId)
            );

        $channel->sendMessage($message);
    }

    protected static function displayName(Member $member): string
    {
        $user = $member->user;

        return $member->nick
            ?? $user?->global_name
            ?? $user?->username
            ?? $member->id;
    }

    protected static function avatarUrl(Member $member): string
    {
        return $member->avatar
            ?? $member->user?->avatar
            ?? 'https://cdn.discordapp.com/embed/avatars/0.png';
    }
}

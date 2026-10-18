<?php

namespace App\Services;

use App\Enums\Discord\KnownChannel;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownServer;
use App\Enums\PlayerType;
use App\Models\Player;
use App\Models\Team;
use Discord\Builders\MessageBuilder;
use Discord\Discord;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\User\Member;

class PlayerSync {
    public static function syncGuild(Discord $discord): void {
        $guildId = KnownServer::TaskmanTactics->getId();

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

    public static function upsertFromMember(Member $member): ?Player {
        $team = self::teamForMember($member);

        if ($team === null) {
            return null;
        }

        $type = self::resolveType($member);

        if ($type === null) {
            $hadPlayer = Player::query()->where('discord_id', $member->id)->exists();
            self::revokeByDiscordId($member->id);
            self::warnInvalidPlayerType($member, $hadPlayer, $team);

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

    public static function revokeByDiscordId(string $discordId): void {
        Player::query()
            ->where('discord_id', $discordId)
            ->each(fn (Player $player) => $player->delete());
    }

    public static function resolveType(Member $member): ?PlayerType {
        $taskerRoleId = KnownRole::Tasker->getId();
        $contestantRoleId = KnownRole::Contestant->getId();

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

    public static function memberHasAnyTeamRole(Member $member): bool {
        foreach (KnownRole::teams() as $role) {
            $roleId = $role->getId();

            if ($roleId !== null && self::memberHasRole($member, $roleId)) {
                return true;
            }
        }

        return false;
    }

    public static function isConfigured(): bool {
        return self::teamRolesConfigured() && self::playerTypeRolesConfigured();
    }

    public static function teamRolesConfigured(): bool {
        foreach (KnownRole::teams() as $role) {
            if ($role->getId() === null) {
                return false;
            }
        }

        return true;
    }

    public static function playerTypeRolesConfigured(): bool {
        return KnownRole::Tasker->getId() !== null
            && KnownRole::Contestant->getId() !== null;
    }

    protected static function teamForMember(Member $member): ?Team {
        foreach (KnownRole::teams() as $role) {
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

    public static function memberHasRole(Member $member, string $roleId): bool {
        foreach ($member->roles as $id => $role) {
            if ((string) $id === $roleId) {
                return true;
            }
        }

        return false;
    }

    protected static function warnInvalidPlayerType(Member $member, bool $hadPlayer, Team $team): void {
        $channelId = KnownChannel::TechWarnings->getId();
        $techMasterRoleId = KnownRole::TechMaster->getId();
        $taskerRoleId = KnownRole::Tasker->getId();
        $contestantRoleId = KnownRole::Contestant->getId();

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
            $hasTasker && $hasContestant => '**BOTH** '.KnownRole::Tasker->getMention().' **AND** '.KnownRole::Contestant->getMention(),
            default => '**NEITHER** '.KnownRole::Tasker->getMention().' **NOR** '.KnownRole::Contestant->getMention(),
        };

        $techMasterMention = KnownRole::TechMaster->getMention();
        $content = <<<EOT
            🚨 {$techMasterMention} 🚨
            <@{$member->id}> is on team <@&{$team->discord_role_id}> but has {$problem} roles!
            EOT;

        $message = MessageBuilder::new()
            ->setContent($content)
            ->setAllowedMentions(
                AllowedMentions::none()->addRole($techMasterRoleId)
            );

        $channel->sendMessage($message);
    }

    protected static function displayName(Member $member): string {
        $user = $member->user;

        return $member->nick
            ?? $user?->global_name
            ?? $user?->username
            ?? $member->id;
    }

    protected static function avatarUrl(Member $member): string {
        return $member->avatar
            ?? $member->user?->avatar
            ?? 'https://cdn.discordapp.com/embed/avatars/0.png';
    }
}

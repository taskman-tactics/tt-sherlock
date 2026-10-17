<?php

namespace App\Services;

use App\Enums\Discord\DiscordRole;
use App\Enums\Discord\DiscordServer;
use App\Models\Team;
use Discord\Discord;
use Discord\Parts\Guild\Role\Role;

class TeamSync
{
    public static function syncGuild(Discord $discord): void
    {
        $guildId = DiscordServer::TaskmanTactics->getId();

        if ($guildId === null) {
            return;
        }

        $guild = $discord->guilds->get('id', $guildId);

        if ($guild === null) {
            return;
        }

        foreach (DiscordRole::teams() as $role) {
            $roleId = $role->getId();

            if ($roleId === null) {
                continue;
            }

            $discordRole = $guild->roles->get('id', $roleId);

            if (! $discordRole instanceof Role) {
                continue;
            }

            self::upsertFromRole($discordRole);
        }
    }

    public static function upsertFromRole(Role $role): ?Team
    {
        if (! self::isTrackedRoleId($role->id)) {
            return null;
        }

        $team = Team::query()->firstOrNew([
            'discord_role_id' => $role->id,
        ]);

        $team->name = $role->name;
        $team->color = self::colorHex($role);
        $team->save();

        return $team;
    }

    public static function isTrackedRoleId(?string $roleId): bool
    {
        if ($roleId === null) {
            return false;
        }

        foreach (DiscordRole::teams() as $role) {
            if ($role->getId() === $roleId) {
                return true;
            }
        }

        return false;
    }

    protected static function colorHex(Role $role): string
    {
        return sprintf('#%06X', $role->color & 0xFFFFFF);
    }
}

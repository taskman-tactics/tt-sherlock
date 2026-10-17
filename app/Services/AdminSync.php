<?php

namespace App\Services;

use App\Enums\Discord\DiscordRole;
use App\Enums\Discord\DiscordServer;
use App\Models\Admin;
use Discord\Discord;
use Discord\Parts\Guild\Member\Member;
use Illuminate\Support\Str;

class AdminSync
{
    public static function syncGuild(Discord $discord): void
    {
        $guildId = DiscordServer::TaskmanTactics->getId();
        $adminRoleId = DiscordRole::Admin->getId();

        if ($guildId === null || $adminRoleId === null) {
            return;
        }

        $guild = $discord->guilds->get('id', $guildId);

        if ($guild === null) {
            return;
        }

        $activeDiscordUserIds = [];

        foreach ($guild->members as $member) {
            if (! $member instanceof Member || ! self::memberHasRole($member, $adminRoleId)) {
                continue;
            }

            self::upsertFromMember($member);
            $activeDiscordUserIds[] = $member->id;
        }

        $orphans = Admin::query()->whereNotNull('discord_user_id');

        if ($activeDiscordUserIds !== []) {
            $orphans->whereNotIn('discord_user_id', $activeDiscordUserIds);
        }

        $orphans->each(fn (Admin $admin) => $admin->delete());
    }

    public static function upsertFromMember(Member $member): Admin
    {
        $admin = Admin::withTrashed()->firstOrNew([
            'discord_user_id' => $member->id,
        ]);

        $isNew = ! $admin->exists;

        $admin->name = self::displayName($member);
        $admin->avatar_url = self::avatarUrl($member);

        if ($isNew) {
            $admin->email = null;
            $admin->password = Str::password(32);
        }

        if ($admin->trashed()) {
            $admin->restore();
        } else {
            $admin->save();
        }

        return $admin;
    }

    public static function revokeByDiscordUserId(string $discordUserId): void
    {
        Admin::query()
            ->where('discord_user_id', $discordUserId)
            ->each(fn (Admin $admin) => $admin->delete());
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

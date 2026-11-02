<?php

use App\Enums\Discord\KnownChannel;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownServer;
use App\Enums\Discord\KnownUser;

return [

    /*
    |--------------------------------------------------------------------------
    | Event Schedule
    |--------------------------------------------------------------------------
    |
    | Contest start time (UTC). Reinforcement arrival thresholds are every
    | six hours from this instant, unless a Territory's first Reinforcement
    | since Capture falls in Reinforcement grace.
    |
    */

    'event_starts_at' => env('EVENT_STARTS_AT', '2026-10-30T16:07:00Z'),

    /*
    |--------------------------------------------------------------------------
    | Territory Channel Visibility Grace
    |--------------------------------------------------------------------------
    |
    | After a Team no longer meets Territory channel visibility criteria but
    | still has View on Discord, keep View until this many minutes have passed.
    | The grace cache entry TTL must be at least double the grace window
    | (enforced at read time).
    |
    */

    'territory_channel_visibility_grace_minutes' => (int) env(
        'TERRITORY_CHANNEL_VISIBILITY_GRACE_MINUTES',
        15,
    ),

    'territory_channel_visibility_grace_cache_ttl_minutes' => (int) env(
        'TERRITORY_CHANNEL_VISIBILITY_GRACE_CACHE_TTL_MINUTES',
        30,
    ),

    /*
    |--------------------------------------------------------------------------
    | Attack Statistics
    |--------------------------------------------------------------------------
    |
    | Sample size for `/simulate` Monte Carlo Attack Statistics. Changing this
    | requires a bot restart so the slash command description stays in sync.
    |
    */

    'attack_statistics_samples' => (int) env('ATTACK_STATISTICS_SAMPLES', 10000),

    /*
    |--------------------------------------------------------------------------
    | Default Server
    |--------------------------------------------------------------------------
    |
    | The KnownServer used when a channel, role, or user config entry is a bare
    | ID string (no explicit server). Most entities live on this guild.
    |
    */

    'default_server' => KnownServer::TaskmanTactics,

    /*
    |--------------------------------------------------------------------------
    | Servers
    |--------------------------------------------------------------------------
    |
    | Discord guild IDs keyed by KnownServer case value. These identify the
    | Taskman Tactics (and any other) servers the bot operates in.
    |
    */

    'servers' => [
        KnownServer::TaskmanTactics->value => env('TASKMAN_TACTICS_GUILD_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    |
    | Discord user IDs keyed by KnownUser case value. Each entry may be a bare
    | ID string (resolved against the default server) or an array with `id`
    | and optional `server` keys.
    |
    */

    'users' => [
        KnownUser::Alan->value => env('ALAN_USER_ID'),
        KnownUser::Phapha->value => env('PHAPHA_USER_ID'),
        KnownUser::Keltic->value => env('KELTIC_USER_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Channels
    |--------------------------------------------------------------------------
    |
    | Discord channel IDs keyed by KnownChannel case value. Same string-or-
    | array shape as users: bare ID implies the default server.
    |
    */

    'channels' => [
        KnownChannel::TechWarnings->value => env('TECH_WARNINGS_CHANNEL_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    |
    | Discord role IDs keyed by KnownRole case value. Grouped into admin,
    | team, and player roles used by sync and permission checks. Bare ID
    | strings resolve against the default server.
    |
    */

    'roles' => [
        // admin roles
        KnownRole::Admin->value => env('ADMIN_ROLE_ID'),
        KnownRole::TechMaster->value => env('TECH_MASTER_ROLE_ID'),
        // team roles
        KnownRole::TeamBandos->value => env('TEAM_BANDOS_ROLE_ID'),
        KnownRole::TeamSaradomin->value => env('TEAM_SARADOMIN_ROLE_ID'),
        KnownRole::TeamZamorak->value => env('TEAM_ZAMORAK_ROLE_ID'),
        KnownRole::TeamArmadyl->value => env('TEAM_ARMADYL_ROLE_ID'),
        // player roles
        KnownRole::Captain->value => env('CAPTAIN_ROLE_ID'),
        KnownRole::Lieutenant->value => env('LIEUTENANT_ROLE_ID'),
        KnownRole::Tasker->value => env('TASKER_ROLE_ID'),
        KnownRole::Contestant->value => env('CONTESTANT_ROLE_ID'),
    ],

];

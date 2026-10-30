<?php

namespace App\Tasks;

use App\Enums\Discord\KnownServer;
use App\Models\Region;
use App\Models\Team;
use App\Models\Territory;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Overwrite;
use Discord\Parts\Guild\Guild;
use Discord\Parts\Guild\Role;
use Laracord\Tasks\Task;
use React\Promise\PromiseInterface;
use Throwable;

use function Discord\promiseFromGenerator;
use function React\Promise\resolve;

class DiscordStructureSyncTask extends Task {
    protected int $interval = 60;

    public function handle(): void {
        promiseFromGenerator($this->sync())
            ->then(null, function ($error): void {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error("Discord structure sync failed: {$reason}");
            });
    }

    /**
     * @return \Generator<int, PromiseInterface, mixed, void>
     */
    private function sync(): \Generator {
        $server = KnownServer::TaskmanTactics;
        $guild = $server->getObject();

        if (! $guild instanceof Guild) {
            $this->logger()->error("Couldn't get guild object for server {$server->value}");

            return;
        }

        $regionsSynced = 0;
        foreach (Region::all() as $region) {
            yield $this->syncRegion($guild, $region);
            $regionsSynced++;
        }

        $territoriesSynced = 0;
        foreach (Territory::with(['region', 'capturedBy'])->get() as $territory) {
            yield $this->syncTerritory($guild, $territory);
            $territoriesSynced++;
        }

        $taskerChannelsSynced = 0;
        $bankChannelsSynced = 0;
        foreach (Team::all() as $team) {
            yield $this->syncTeamTaskerSubmissionsChannel($guild, $team);
            $taskerChannelsSynced++;
            yield $this->syncTeamBankScreenshotsChannel($guild, $team);
            $bankChannelsSynced++;
        }

        $teamChannelAccess = $this->buildTeamChannelAccess();
        $territoryChannelIds = Territory::query()
            ->whereNotNull('discord_channel_id')
            ->pluck('discord_channel_id')
            ->all();

        $permissionsSynced = 0;
        foreach ($teamChannelAccess as $discordRoleId => $channelIds) {
            yield $this->syncTeamChannelPermissions(
                $guild,
                $discordRoleId,
                $channelIds,
                $territoryChannelIds,
            );
            $permissionsSynced++;
        }

        $this->logger()->info(
            "Synced {$regionsSynced} regions, {$territoriesSynced} territories,"
            ." {$taskerChannelsSynced} tasker submission channels,"
            ." {$bankChannelsSynced} bank screenshots channels,"
            ." and channel permissions for {$permissionsSynced} teams"
        );
    }

    /**
     * Channel IDs each team role should be able to view: held territories plus
     * any territory adjacent to a held one.
     *
     * @return array<string, list<string>> discord role id => discord channel ids
     */
    private function buildTeamChannelAccess(): array {
        $access = [];

        $teams = Team::query()
            ->with([
                'heldTerritories:id,captured_by_team_id,discord_channel_id',
                'heldTerritories.adjacentTerritories:id,discord_channel_id',
            ])
            ->get(['id', 'discord_role_id']);

        foreach ($teams as $team) {
            $channelIds = [];

            foreach ($team->heldTerritories as $held) {
                if (filled($held->discord_channel_id)) {
                    $channelIds[$held->discord_channel_id] = true;
                }

                foreach ($held->adjacentTerritories as $adjacent) {
                    if (filled($adjacent->discord_channel_id)) {
                        $channelIds[$adjacent->discord_channel_id] = true;
                    }
                }
            }

            $access[$team->discord_role_id] = array_keys($channelIds);
        }

        return $access;
    }

    /**
     * @param  list<string>  $allowedChannelIds
     * @param  list<string>  $territoryChannelIds
     */
    private function syncTeamChannelPermissions(
        Guild $guild,
        string $discordRoleId,
        array $allowedChannelIds,
        array $territoryChannelIds,
    ): PromiseInterface {
        return promiseFromGenerator(
            $this->doSyncTeamChannelPermissions(
                $guild,
                $discordRoleId,
                $allowedChannelIds,
                $territoryChannelIds,
            )
        )->then(
            fn () => null,
            function ($error) use ($discordRoleId): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "Failed to sync channel permissions for team role {$discordRoleId}: {$reason}"
                );

                return null;
            },
        );
    }

    /**
     * @param  list<string>  $allowedChannelIds
     * @param  list<string>  $territoryChannelIds
     * @return \Generator<int, PromiseInterface, mixed, void>
     */
    private function doSyncTeamChannelPermissions(
        Guild $guild,
        string $discordRoleId,
        array $allowedChannelIds,
        array $territoryChannelIds,
    ): \Generator {
        $role = $guild->roles->get('id', $discordRoleId);
        if (! $role instanceof Role) {
            $this->logger()->warning("Team role {$discordRoleId} missing in guild; skipping permission sync");

            return;
        }

        $allowed = array_fill_keys($allowedChannelIds, true);

        foreach ($territoryChannelIds as $channelId) {
            $channel = $guild->channels->get('id', $channelId);
            if (! $this->isTerritoryChannel($channel)) {
                $this->logger()->warning(
                    "Skipping permission sync for missing territory channel {$channelId} (role {$discordRoleId})"
                );

                continue;
            }

            if (isset($allowed[$channelId])) {
                yield $this->grantTeamViewChannel($channel, $role);
            } else {
                yield $this->revokeTeamViewChannel($channel, $role);
            }
        }
    }

    private function grantTeamViewChannel(Channel $channel, Role $role): PromiseInterface {
        $existing = $channel->overwrites->get('id', $role->id);

        if ($existing instanceof Overwrite
            && $existing->allow->view_channel
            && ! $existing->deny->view_channel
        ) {
            return resolve(null);
        }

        if ($existing instanceof Overwrite) {
            $existing->allow->view_channel = true;
            $existing->deny->view_channel = false;

            return $channel->setOverwrite($role, $existing);
        }

        return $channel->setPermissions($role, ['view_channel']);
    }

    private function revokeTeamViewChannel(Channel $channel, Role $role): PromiseInterface {
        $existing = $channel->overwrites->get('id', $role->id);
        if (! $existing instanceof Overwrite || ! $existing->allow->view_channel) {
            return resolve(null);
        }

        $existing->allow->view_channel = false;

        if ($this->overwriteIsEmpty($existing)) {
            return $channel->overwrites->delete($existing);
        }

        return $channel->setOverwrite($role, $existing);
    }

    private function overwriteIsEmpty(Overwrite $overwrite): bool {
        return (string) $overwrite->allow->bitwise === '0'
            && (string) $overwrite->deny->bitwise === '0';
    }

    private function syncRegion(Guild $guild, Region $region): PromiseInterface {
        return $this->doSyncRegion($guild, $region)->then(
            fn () => null,
            function ($error) use ($region): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error("Failed to sync region {$region->id} ({$region->name}): {$reason}");

                return null;
            },
        );
    }

    private function doSyncRegion(Guild $guild, Region $region): PromiseInterface {
        if ($region->discord_section_id === null) {
            return $this->createRegionSection($guild, $region);
        }

        $section = $guild->channels->get('id', $region->discord_section_id);
        if (! $this->isRegionSection($section)) {
            $this->logger()->warning(
                "Region {$region->id} section {$region->discord_section_id} missing; recreating"
            );

            return $this->createRegionSection($guild, $region);
        }

        if ($section->name === $region->name) {
            return resolve($section);
        }

        $section->name = $region->name;

        return $section->save();
    }

    private function createRegionSection(Guild $guild, Region $region): PromiseInterface {
        $section = $guild->channels->create([
            'name' => $region->name,
            'type' => Channel::TYPE_GUILD_CATEGORY,
        ]);

        return $section->save()->then(function (Channel $section) use ($region): Channel {
            $region->discord_section_id = $section->id;
            $region->save();

            return $section;
        });
    }

    private function syncTerritory(Guild $guild, Territory $territory): PromiseInterface {
        return $this->doSyncTerritory($guild, $territory)->then(
            fn () => null,
            function ($error) use ($territory): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "Failed to sync territory {$territory->id} ({$territory->name}): {$reason}"
                );

                return null;
            },
        );
    }

    private function doSyncTerritory(Guild $guild, Territory $territory): PromiseInterface {
        $region = $territory->region;
        if (! $region instanceof Region || $region->discord_section_id === null) {
            $this->logger()->warning(
                "Territory {$territory->id} ({$territory->name}) skipped; region section is not synced"
            );

            return resolve(null);
        }

        if ($territory->discord_channel_id === null) {
            return $this->createTerritoryChannel($guild, $territory, $region->discord_section_id);
        }

        $channel = $guild->channels->get('id', $territory->discord_channel_id);
        if (! $this->isTerritoryChannel($channel)) {
            $this->logger()->warning(
                "Territory {$territory->id} channel {$territory->discord_channel_id} missing; recreating"
            );

            return $this->createTerritoryChannel($guild, $territory, $region->discord_section_id);
        }

        $needsSave = false;

        if ($channel->name !== $territory->slug) {
            $channel->name = $territory->slug;
            $needsSave = true;
        }

        if ($channel->parent_id !== $region->discord_section_id) {
            $channel->parent_id = $region->discord_section_id;
            $needsSave = true;
        }

        $topic = $this->territoryChannelTopic($territory);
        if ($channel->topic !== $topic) {
            $channel->topic = $topic;
            $needsSave = true;
        }

        if (! $needsSave) {
            return resolve($channel);
        }

        return $channel->save();
    }

    private function createTerritoryChannel(
        Guild $guild,
        Territory $territory,
        string $sectionId,
    ): PromiseInterface {
        $attributes = [
            'name' => $territory->slug,
            'type' => Channel::TYPE_GUILD_TEXT,
            'parent_id' => $sectionId,
            'topic' => $this->territoryChannelTopic($territory),
        ];

        // Discord does not copy category overwrites on create; matching them is
        // what marks the channel as permission-synced with its parent.
        $overwrites = $this->categoryPermissionOverwrites($guild, $sectionId);
        if ($overwrites !== null) {
            $attributes['permission_overwrites'] = $overwrites;
        }

        $channel = $guild->channels->create($attributes);

        return $channel->save()->then(function (Channel $channel) use ($territory): Channel {
            $territory->discord_channel_id = $channel->id;
            $territory->save();

            return $channel;
        });
    }

    /**
     * @return list<array{id: string, type: int, allow: int|string, deny: int|string}>|null
     */
    private function categoryPermissionOverwrites(Guild $guild, string $sectionId): ?array {
        $section = $guild->channels->get('id', $sectionId);
        if (! $this->isRegionSection($section)) {
            return null;
        }

        $overwrites = [];
        foreach ($section->overwrites as $overwrite) {
            if ($overwrite instanceof Overwrite) {
                $overwrites[] = $overwrite->getUpdatableAttributes();
            }
        }

        return $overwrites;
    }

    private function syncTeamTaskerSubmissionsChannel(Guild $guild, Team $team): PromiseInterface {
        return $this->doSyncTeamTaskerSubmissionsChannel($guild, $team)->then(
            fn () => null,
            function ($error) use ($team): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "Failed to sync tasker submissions channel for team {$team->id} ({$team->name}): {$reason}"
                );

                return null;
            },
        );
    }

    private function doSyncTeamTaskerSubmissionsChannel(Guild $guild, Team $team): PromiseInterface {
        if ($team->discord_section_id === null) {
            $this->logger()->warning(
                "Team {$team->id} ({$team->name}) skipped; discord_section_id is not set"
            );

            return resolve(null);
        }

        $section = $guild->channels->get('id', $team->discord_section_id);
        if (! $this->isRegionSection($section)) {
            $this->logger()->warning(
                "Team {$team->id} ({$team->name}) skipped; section {$team->discord_section_id} missing"
            );

            return resolve(null);
        }

        if ($team->tasker_submissions_discord_channel_id !== null) {
            $channel = $guild->channels->get('id', $team->tasker_submissions_discord_channel_id);
            if ($this->isTerritoryChannel($channel)) {
                return resolve($channel);
            }

            $this->logger()->warning(
                "Team {$team->id} tasker submissions channel {$team->tasker_submissions_discord_channel_id} missing; recreating"
            );
            $team->tasker_submissions_discord_channel_id = null;
            $team->save();
        }

        return $this->createTaskerSubmissionsChannel($guild, $team, $team->discord_section_id);
    }

    private function createTaskerSubmissionsChannel(
        Guild $guild,
        Team $team,
        string $sectionId,
    ): PromiseInterface {
        $channel = $guild->channels->create([
            'name' => 'tasker-submissions',
            'type' => Channel::TYPE_GUILD_TEXT,
            'parent_id' => $sectionId,
        ]);

        return $channel->save()->then(function (Channel $channel) use ($team): Channel {
            $team->tasker_submissions_discord_channel_id = $channel->id;
            $team->save();

            return $channel;
        });
    }

    private function syncTeamBankScreenshotsChannel(Guild $guild, Team $team): PromiseInterface {
        return $this->doSyncTeamBankScreenshotsChannel($guild, $team)->then(
            fn () => null,
            function ($error) use ($team): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "Failed to sync bank screenshots channel for team {$team->id} ({$team->name}): {$reason}"
                );

                return null;
            },
        );
    }

    private function doSyncTeamBankScreenshotsChannel(Guild $guild, Team $team): PromiseInterface {
        if ($team->discord_section_id === null) {
            $this->logger()->warning(
                "Team {$team->id} ({$team->name}) skipped bank screenshots channel; discord_section_id is not set"
            );

            return resolve(null);
        }

        $section = $guild->channels->get('id', $team->discord_section_id);
        if (! $this->isRegionSection($section)) {
            $this->logger()->warning(
                "Team {$team->id} ({$team->name}) skipped bank screenshots channel; section {$team->discord_section_id} missing"
            );

            return resolve(null);
        }

        if ($team->bank_screenshots_discord_channel_id !== null) {
            $channel = $guild->channels->get('id', $team->bank_screenshots_discord_channel_id);
            if ($this->isTerritoryChannel($channel)) {
                return resolve($channel);
            }

            $this->logger()->warning(
                "Team {$team->id} bank screenshots channel {$team->bank_screenshots_discord_channel_id} missing; recreating"
            );
            $team->bank_screenshots_discord_channel_id = null;
            $team->save();
        }

        return $this->createBankScreenshotsChannel($guild, $team, $team->discord_section_id);
    }

    private function createBankScreenshotsChannel(
        Guild $guild,
        Team $team,
        string $sectionId,
    ): PromiseInterface {
        $channel = $guild->channels->create([
            'name' => 'bank-screenshots',
            'type' => Channel::TYPE_GUILD_TEXT,
            'parent_id' => $sectionId,
        ]);

        return $channel->save()->then(function (Channel $channel) use ($team): Channel {
            $team->bank_screenshots_discord_channel_id = $channel->id;
            $team->save();

            return $channel;
        });
    }

    private function territoryChannelTopic(Territory $territory): string {
        $holder = $territory->capturedBy;
        $heldBy = $holder !== null
            ? "<@&{$holder->discord_role_id}>"
            : 'None';

        $territoryLink = "https://map.taskman-tactics.win/territories/{$territory->slug}";
        $regionLink = "https://map.taskman-tactics.win/regions/{$territory->region->id}";

        // Leading "." so Discord keeps the following newline in the channel topic.
        return <<<TOPIC
			.
			**Territory:** [{$territory->name}]({$territoryLink})
			**Region:** [{$territory->region->name}]({$regionLink})
			**Held by:** {$heldBy}
			**Defence:** {$territory->current_hitpoints}/{$territory->max_hitpoints}
			TOPIC;
    }

    private function isRegionSection(mixed $section): bool {
        return $section instanceof Channel
            && $section->type === Channel::TYPE_GUILD_CATEGORY;
    }

    private function isTerritoryChannel(mixed $channel): bool {
        return $channel instanceof Channel
            && $channel->type === Channel::TYPE_GUILD_TEXT;
    }
}

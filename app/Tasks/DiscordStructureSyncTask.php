<?php

namespace App\Tasks;

use App\Enums\Discord\KnownServer;
use App\Enums\SubmissionStatus;
use App\Models\Region;
use App\Models\Submission;
use App\Models\Team;
use App\Models\Territory;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Overwrite;
use Discord\Parts\Guild\Guild;
use Discord\Parts\Guild\Role;
use Illuminate\Support\Facades\Cache;
use Laracord\Tasks\Task;
use React\Promise\PromiseInterface;
use Throwable;

use function Discord\promiseFromGenerator;
use function React\Promise\reject;
use function React\Promise\resolve;

class DiscordStructureSyncTask extends Task {
    protected int $interval = 60;

    private int $dupeChInFlight = 0;

    public function handle(): void {
        $runId = bin2hex(random_bytes(4));
        $overlapping = $this->dupeChInFlight > 0;

        if ($overlapping) {
            $this->dupeChLog('warning', 'overlapping sync start', [
                'runId' => $runId,
                'inFlight' => $this->dupeChInFlight,
            ]);
        } else {
            $this->dupeChLog('info', 'sync start', [
                'runId' => $runId,
                'inFlight' => $this->dupeChInFlight,
            ]);
        }

        $this->dupeChInFlight++;

        promiseFromGenerator($this->sync($runId))
            ->then(
                function () use ($runId): void {
                    $this->dupeChInFlight = max(0, $this->dupeChInFlight - 1);
                    $this->dupeChLog('info', 'sync end', [
                        'runId' => $runId,
                        'inFlight' => $this->dupeChInFlight,
                    ]);
                },
                function ($error) use ($runId): void {
                    $this->dupeChInFlight = max(0, $this->dupeChInFlight - 1);
                    $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                    $this->dupeChLog('error', 'sync failed', [
                        'runId' => $runId,
                        'inFlight' => $this->dupeChInFlight,
                        'error' => $reason,
                    ]);
                    $this->logger()->error("[{$runId}] Discord structure sync failed: {$reason}");
                },
            );
    }

    /**
     * @return \Generator<int, PromiseInterface, mixed, void>
     */
    private function sync(string $runId): \Generator {
        $server = KnownServer::TaskmanTactics;
        $guild = $server->getObject();

        if (! $guild instanceof Guild) {
            $this->logger()->error("[{$runId}] Couldn't get guild object for server {$server->value}");

            return;
        }

        $regionsSynced = 0;
        foreach (Region::all() as $region) {
            yield $this->syncRegion($guild, $region, $runId);
            $regionsSynced++;
        }

        $territoriesSynced = 0;
        foreach (Territory::with(['region', 'capturedBy'])->get() as $territory) {
            yield $this->syncTerritory($guild, $territory, $runId);
            $territoriesSynced++;
        }

        $taskerChannelsSynced = 0;
        $bankChannelsSynced = 0;
        foreach (Team::all() as $team) {
            yield $this->syncTeamTaskerSubmissionsChannel($guild, $team, $runId);
            $taskerChannelsSynced++;
            yield $this->syncTeamBankScreenshotsChannel($guild, $team, $runId);
            $bankChannelsSynced++;
        }

        $teamChannelAccess = $this->buildTeamChannelAccess();
        $territoryIdByChannelId = Territory::query()
            ->whereNotNull('discord_channel_id')
            ->pluck('id', 'discord_channel_id')
            ->all();
        $territoryChannelIds = array_keys($territoryIdByChannelId);

        $permissionsSynced = 0;
        foreach ($teamChannelAccess as $discordRoleId => $access) {
            yield $this->syncTeamChannelPermissions(
                $guild,
                $discordRoleId,
                $access['team_id'],
                $access['channel_ids'],
                $territoryChannelIds,
                $territoryIdByChannelId,
                $runId,
            );
            $permissionsSynced++;
        }

        $this->logger()->info(
            "[{$runId}] Synced {$regionsSynced} regions, {$territoriesSynced} territories,"
            ." {$taskerChannelsSynced} tasker submission channels,"
            ." {$bankChannelsSynced} bank screenshots channels,"
            ." and channel permissions for {$permissionsSynced} teams"
        );
    }

    /**
     * Channel IDs each team role should be able to view: held territories,
     * territories adjacent to a held one, or territories with a pending
     * Submission from that Team.
     *
     * @return array<string, array{team_id: int, channel_ids: list<string>}>
     */
    private function buildTeamChannelAccess(): array {
        $access = [];
        $pendingChannelIdsByTeamId = $this->pendingSubmissionChannelIdsByTeamId();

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

            foreach ($pendingChannelIdsByTeamId[(int) $team->id] ?? [] as $channelId => $_) {
                $channelIds[$channelId] = true;
            }

            // honestly this is bad but I just cba
            $channelIds['1565766219108188302'] = true;

            $access[$team->discord_role_id] = [
                'team_id' => (int) $team->id,
                'channel_ids' => array_keys($channelIds),
            ];
        }

        return $access;
    }

    /**
     * @return array<int, array<string, true>> team id => discord channel id => true
     */
    private function pendingSubmissionChannelIdsByTeamId(): array {
        $byTeam = [];

        $submissions = Submission::query()
            ->where('status', SubmissionStatus::Pending)
            ->with([
                'submittedBy:id,team_id',
                'task:id,activity_id',
                'task.activity:id,territory_id',
                'task.activity.territory:id,discord_channel_id',
            ])
            ->get();

        foreach ($submissions as $submission) {
            $teamId = $submission->submittedBy?->team_id;
            $channelId = $submission->task?->activity?->territory?->discord_channel_id;

            if ($teamId === null || ! filled($channelId)) {
                continue;
            }

            $byTeam[(int) $teamId][$channelId] = true;
        }

        return $byTeam;
    }

    /**
     * @param  list<string>  $allowedChannelIds
     * @param  list<string>  $territoryChannelIds
     * @param  array<string, int>  $territoryIdByChannelId
     */
    private function syncTeamChannelPermissions(
        Guild $guild,
        string $discordRoleId,
        int $teamId,
        array $allowedChannelIds,
        array $territoryChannelIds,
        array $territoryIdByChannelId,
        string $runId,
    ): PromiseInterface {
        return promiseFromGenerator(
            $this->doSyncTeamChannelPermissions(
                $guild,
                $discordRoleId,
                $teamId,
                $allowedChannelIds,
                $territoryChannelIds,
                $territoryIdByChannelId,
                $runId,
            )
        )->then(
            fn () => null,
            function ($error) use ($discordRoleId, $runId): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "[{$runId}] Failed to sync channel permissions for team role {$discordRoleId}: {$reason}"
                );

                return null;
            },
        );
    }

    /**
     * @param  list<string>  $allowedChannelIds
     * @param  list<string>  $territoryChannelIds
     * @param  array<string, int>  $territoryIdByChannelId
     * @return \Generator<int, PromiseInterface, mixed, void>
     */
    private function doSyncTeamChannelPermissions(
        Guild $guild,
        string $discordRoleId,
        int $teamId,
        array $allowedChannelIds,
        array $territoryChannelIds,
        array $territoryIdByChannelId,
        string $runId,
    ): \Generator {
        $this->dupeChLog('info', 'perm-sync team start', [
            'runId' => $runId,
            'teamId' => $teamId,
            'roleId' => $discordRoleId,
            'allowedCount' => count($allowedChannelIds),
            'territoryChannelCount' => count($territoryChannelIds),
        ]);

        $role = $guild->roles->get('id', $discordRoleId);
        if (! $role instanceof Role) {
            $this->logger()->warning("[{$runId}] Team role {$discordRoleId} missing in guild; skipping permission sync");

            return;
        }

        $allowed = array_fill_keys($allowedChannelIds, true);

        foreach ($territoryChannelIds as $channelId) {
            $channel = $guild->channels->get('id', $channelId);
            if (! $this->isTerritoryChannel($channel)) {
                $this->logger()->warning(
                    "[{$runId}] Skipping permission sync for missing territory channel {$channelId} (role {$discordRoleId})"
                );
                $this->dupeChLog('warning', 'perm-sync skip missing channel', [
                    'runId' => $runId,
                    'teamId' => $teamId,
                    'roleId' => $discordRoleId,
                    'channelId' => $channelId,
                    'getType' => get_debug_type($channel),
                ]);

                continue;
            }

            $territoryId = $territoryIdByChannelId[$channelId] ?? null;
            if ($territoryId === null) {
                continue;
            }

            if (isset($allowed[$channelId])) {
                $this->clearVisibilityGrace($teamId, (int) $territoryId);
                yield $this->grantTeamViewChannel($channel, $role, $runId, (int) $territoryId);
            } else {
                yield $this->revokeTeamViewChannelIfGraceExpired(
                    $channel,
                    $role,
                    $teamId,
                    (int) $territoryId,
                    $runId,
                );
            }
        }
    }

    private function grantTeamViewChannel(
        Channel $channel,
        Role $role,
        string $runId,
        int $territoryId,
    ): PromiseInterface {
        $existing = $channel->overwrites->get('id', $role->id);

        if ($existing instanceof Overwrite
            && $existing->allow->view_channel
            && ! $existing->deny->view_channel
        ) {
            return resolve(null);
        }

        // DiscordPHP short-circuits setOverwrite/setPermissions when created=false.
        $this->ensureExistingChannelMarkedCreated($channel);

        $createdBefore = (bool) $channel->created;
        $op = $existing instanceof Overwrite ? 'setOverwrite' : 'setPermissions';

        $this->dupeChLog('info', 'perm-sync grant start', [
            'runId' => $runId,
            'territoryId' => $territoryId,
            'channelId' => $channel->id,
            'roleId' => $role->id,
            'op' => $op,
            'createdBefore' => $createdBefore,
        ]);

        if ($existing instanceof Overwrite) {
            $existing->allow->view_channel = true;
            $existing->deny->view_channel = false;

            $promise = $channel->setOverwrite($role, $existing);
        } else {
            $promise = $channel->setPermissions($role, ['view_channel']);
        }

        return $this->dupeChObserveCreatedAfter($promise, $channel, $runId, 'perm-sync grant settled', [
            'territoryId' => $territoryId,
            'channelId' => $channel->id,
            'roleId' => $role->id,
            'op' => $op,
            'createdBefore' => $createdBefore,
        ]);
    }

    private function revokeTeamViewChannelIfGraceExpired(
        Channel $channel,
        Role $role,
        int $teamId,
        int $territoryId,
        string $runId,
    ): PromiseInterface {
        $existing = $channel->overwrites->get('id', $role->id);
        if (! $existing instanceof Overwrite || ! $existing->allow->view_channel) {
            $this->clearVisibilityGrace($teamId, $territoryId);

            return resolve(null);
        }

        if (! $this->visibilityGraceHasExpired($teamId, $territoryId)) {
            return resolve(null);
        }

        $this->clearVisibilityGrace($teamId, $territoryId);

        return $this->revokeTeamViewChannel($channel, $role, $runId, $territoryId);
    }

    private function revokeTeamViewChannel(
        Channel $channel,
        Role $role,
        string $runId,
        int $territoryId,
    ): PromiseInterface {
        $existing = $channel->overwrites->get('id', $role->id);
        if (! $existing instanceof Overwrite || ! $existing->allow->view_channel) {
            return resolve(null);
        }

        // DiscordPHP short-circuits setOverwrite when created=false.
        $this->ensureExistingChannelMarkedCreated($channel);

        $existing->allow->view_channel = false;

        if ($this->overwriteIsEmpty($existing)) {
            $createdBefore = (bool) $channel->created;
            $this->dupeChLog('info', 'overwrite delete start', [
                'runId' => $runId,
                'territoryId' => $territoryId,
                'channelId' => $channel->id,
                'roleId' => $role->id,
                'createdBefore' => $createdBefore,
                'allowBitwise' => (string) $existing->allow->bitwise,
                'denyBitwise' => (string) $existing->deny->bitwise,
            ]);

            // DiscordPHP aliases Overwrite::$created to Channel::$created for
            // overwrites loaded from the gateway. Repository delete() sets
            // $part->created = false, which would poison the channel and turn
            // the next topic save into a POST create. Delete a detached copy
            // that does not share that reference.
            $detached = $channel->overwrites->create([
                'id' => $existing->id,
                'type' => $existing->type,
                'allow' => $existing->allow->bitwise,
                'deny' => $existing->deny->bitwise,
            ], true);

            return $channel->overwrites->delete($detached)->then(
                function ($result) use ($channel, $role, $runId, $territoryId, $createdBefore) {
                    $createdAfter = (bool) $channel->created;
                    $fields = [
                        'runId' => $runId,
                        'territoryId' => $territoryId,
                        'channelId' => $channel->id,
                        'roleId' => $role->id,
                        'createdBefore' => $createdBefore,
                        'createdAfter' => $createdAfter,
                    ];

                    if ($createdBefore && ! $createdAfter) {
                        $this->dupeChLog('warning', 'channel.created poisoned by overwrite delete', $fields);
                    } else {
                        $this->dupeChLog('info', 'overwrite delete settled', $fields);
                    }

                    return $result;
                },
                function ($error) use ($channel, $role, $runId, $territoryId, $createdBefore) {
                    $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                    $this->dupeChLog('error', 'overwrite delete rejected', [
                        'runId' => $runId,
                        'territoryId' => $territoryId,
                        'channelId' => $channel->id,
                        'roleId' => $role->id,
                        'createdBefore' => $createdBefore,
                        'createdAfter' => (bool) $channel->created,
                        'error' => $reason,
                    ]);

                    return reject($error instanceof Throwable ? $error : new \RuntimeException($reason));
                },
            );
        }

        $createdBefore = (bool) $channel->created;
        $this->dupeChLog('info', 'perm-sync revoke setOverwrite start', [
            'runId' => $runId,
            'territoryId' => $territoryId,
            'channelId' => $channel->id,
            'roleId' => $role->id,
            'createdBefore' => $createdBefore,
        ]);

        return $this->dupeChObserveCreatedAfter(
            $channel->setOverwrite($role, $existing),
            $channel,
            $runId,
            'perm-sync revoke setOverwrite settled',
            [
                'territoryId' => $territoryId,
                'channelId' => $channel->id,
                'roleId' => $role->id,
                'createdBefore' => $createdBefore,
            ],
        );
    }

    private function visibilityGraceHasExpired(int $teamId, int $territoryId): bool {
        $key = $this->visibilityGraceCacheKey($teamId, $territoryId);
        $graceUntil = Cache::get($key);

        if ($graceUntil === null) {
            $graceMinutes = $this->visibilityGraceMinutes();
            Cache::put(
                $key,
                now()->addMinutes($graceMinutes)->getTimestamp(),
                now()->addMinutes($this->visibilityGraceCacheTtlMinutes()),
            );

            return false;
        }

        return now()->getTimestamp() >= (int) $graceUntil;
    }

    private function clearVisibilityGrace(int $teamId, int $territoryId): void {
        Cache::forget($this->visibilityGraceCacheKey($teamId, $territoryId));
    }

    private function visibilityGraceCacheKey(int $teamId, int $territoryId): string {
        return "territory_channel_visibility_grace:{$teamId}:{$territoryId}";
    }

    private function visibilityGraceMinutes(): int {
        return (int) config('taskman-tactics.territory_channel_visibility_grace_minutes', 15);
    }

    private function visibilityGraceCacheTtlMinutes(): int {
        $graceMinutes = $this->visibilityGraceMinutes();
        $ttlMinutes = (int) config(
            'taskman-tactics.territory_channel_visibility_grace_cache_ttl_minutes',
            30,
        );

        return max($ttlMinutes, 2 * $graceMinutes);
    }

    private function overwriteIsEmpty(Overwrite $overwrite): bool {
        return (string) $overwrite->allow->bitwise === '0'
            && (string) $overwrite->deny->bitwise === '0';
    }

    /**
     * DiscordPHP may leave Channel::$created false after an overwrite delete
     * aliases that flag. Existing guild channels must be marked created so
     * save()/setOverwrite() PATCH/PUT instead of treating them as new parts.
     */
    private function ensureExistingChannelMarkedCreated(Channel $channel): void {
        if ($channel->id !== null && ! $channel->created) {
            $channel->created = true;
        }
    }

    private function syncRegion(Guild $guild, Region $region, string $runId): PromiseInterface {
        return $this->doSyncRegion($guild, $region, $runId)->then(
            fn () => null,
            function ($error) use ($region, $runId): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error("[{$runId}] Failed to sync region {$region->id} ({$region->name}): {$reason}");

                return null;
            },
        );
    }

    private function doSyncRegion(Guild $guild, Region $region, string $runId): PromiseInterface {
        if ($region->discord_section_id === null) {
            return $this->createRegionSection($guild, $region, $runId, 'null-id');
        }

        $section = $guild->channels->get('id', $region->discord_section_id);
        if (! $this->isRegionSection($section)) {
            $this->logger()->warning(
                "[{$runId}] Region {$region->id} section {$region->discord_section_id} missing; recreating"
            );

            return $this->createRegionSection($guild, $region, $runId, 'cache-miss');
        }

        if ($section->name === $region->name) {
            return resolve($section);
        }

        $section->name = $region->name;
        $this->ensureExistingChannelMarkedCreated($section);

        return $section->save();
    }

    private function createRegionSection(
        Guild $guild,
        Region $region,
        string $runId,
        string $reason,
    ): PromiseInterface {
        $this->dupeChLog('info', 'intentional create', [
            'runId' => $runId,
            'kind' => 'region',
            'entityId' => $region->id,
            'name' => $region->name,
            'reason' => $reason,
            'storedSectionId' => $region->discord_section_id ?? 'null',
        ]);

        $section = $guild->channels->create([
            'name' => $region->name,
            'type' => Channel::TYPE_GUILD_CATEGORY,
        ]);

        return $section->save()->then(function (Channel $section) use ($region, $runId, $reason): Channel {
            try {
                $region->discord_section_id = $section->id;
                $region->save();
            } catch (Throwable $error) {
                $this->dupeChLog('warning', 'intentional create discord ok but db save failed', [
                    'runId' => $runId,
                    'kind' => 'region',
                    'entityId' => $region->id,
                    'reason' => $reason,
                    'newChannelId' => $section->id,
                    'error' => $error->getMessage(),
                ]);

                throw $error;
            }

            $this->dupeChLog('info', 'intentional create persisted', [
                'runId' => $runId,
                'kind' => 'region',
                'entityId' => $region->id,
                'reason' => $reason,
                'newChannelId' => $section->id,
                'dbSectionId' => $region->discord_section_id,
            ]);

            return $section;
        });
    }

    private function syncTerritory(Guild $guild, Territory $territory, string $runId): PromiseInterface {
        return $this->doSyncTerritory($guild, $territory, $runId)->then(
            fn () => null,
            function ($error) use ($territory, $runId): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "[{$runId}] Failed to sync territory {$territory->id} ({$territory->name}): {$reason}"
                );

                return null;
            },
        );
    }

    private function doSyncTerritory(Guild $guild, Territory $territory, string $runId): PromiseInterface {
        $region = $territory->region;
        if (! $region instanceof Region || $region->discord_section_id === null) {
            $this->logger()->warning(
                "[{$runId}] Territory {$territory->id} ({$territory->name}) skipped; region section is not synced"
            );

            return resolve(null);
        }

        $storedChannelId = $territory->discord_channel_id;

        if ($storedChannelId === null) {
            $this->dupeChLog('info', 'territory resolve null-id', [
                'runId' => $runId,
                'territoryId' => $territory->id,
                'slug' => $territory->slug,
                'storedChannelId' => 'null',
                'sectionId' => $region->discord_section_id,
            ]);

            return $this->createTerritoryChannel(
                $guild,
                $territory,
                $region->discord_section_id,
                $runId,
                'null-id',
            );
        }

        $channel = $guild->channels->get('id', $storedChannelId);
        if (! $this->isTerritoryChannel($channel)) {
            $this->logger()->warning(
                "[{$runId}] Territory {$territory->id} channel {$storedChannelId} missing; recreating"
            );
            $this->dupeChLog('warning', 'cache-miss recreate', [
                'runId' => $runId,
                'territoryId' => $territory->id,
                'slug' => $territory->slug,
                'storedChannelId' => $storedChannelId,
                'getType' => get_debug_type($channel),
                'getCreated' => $channel instanceof Channel ? ((bool) $channel->created ? '1' : '0') : 'n/a',
                'getChannelType' => $channel instanceof Channel ? (string) $channel->type : 'n/a',
                'sectionId' => $region->discord_section_id,
            ]);

            return $this->createTerritoryChannel(
                $guild,
                $territory,
                $region->discord_section_id,
                $runId,
                'cache-miss',
            );
        }

        $dirtyName = $channel->name !== $territory->slug;
        $dirtyParent = $channel->parent_id !== $region->discord_section_id;
        $topic = $this->territoryChannelTopic($territory);
        $dirtyTopic = $channel->topic !== $topic;

        // Log only when a save is about to happen — created=false with no dirty
        // flags is armed state, not a detonation (would drown signal every minute).
        if ($dirtyName || $dirtyParent || $dirtyTopic) {
            $this->dupeChLog('info', 'territory resolve update', [
                'runId' => $runId,
                'territoryId' => $territory->id,
                'slug' => $territory->slug,
                'channelId' => $channel->id,
                'storedChannelId' => $storedChannelId,
                'created' => (bool) $channel->created,
                'type' => $channel->type,
                'parentId' => $channel->parent_id,
                'dirtyName' => $dirtyName,
                'dirtyParent' => $dirtyParent,
                'dirtyTopic' => $dirtyTopic,
            ]);
        }

        $needsSave = false;

        if ($dirtyName) {
            $channel->name = $territory->slug;
            $needsSave = true;
        }

        if ($dirtyParent) {
            $channel->parent_id = $region->discord_section_id;
            $needsSave = true;
        }

        if ($dirtyTopic) {
            $channel->topic = $topic;
            $needsSave = true;
        }

        if (! $needsSave) {
            return resolve($channel);
        }

        $originalId = (string) $channel->id;
        $createdBeforeHeal = (bool) $channel->created;
        $this->ensureExistingChannelMarkedCreated($channel);
        $createdBefore = (bool) $channel->created;
        $saveFields = [
            'runId' => $runId,
            'territoryId' => $territory->id,
            'slug' => $territory->slug,
            'channelId' => $originalId,
            'storedChannelId' => $storedChannelId,
            'created' => $createdBefore,
            'createdBeforeHeal' => $createdBeforeHeal,
            'dirtyName' => $dirtyName,
            'dirtyParent' => $dirtyParent,
            'dirtyTopic' => $dirtyTopic,
            'type' => $channel->type,
            'parentId' => $channel->parent_id,
        ];

        if (! $createdBefore) {
            $this->dupeChLog(
                'warning',
                'update-save with created=false (will POST create)',
                $saveFields,
            );
        } else {
            $this->dupeChLog('info', 'update-save start', $saveFields);
        }

        return $channel->save()->then(
            function ($saved) use ($originalId, $runId, $territory, $storedChannelId, $createdBefore) {
                $resolvedId = $saved instanceof Channel ? (string) $saved->id : 'null';
                $fields = [
                    'runId' => $runId,
                    'territoryId' => $territory->id,
                    'slug' => $territory->slug,
                    'originalChannelId' => $originalId,
                    'resolvedChannelId' => $resolvedId,
                    'storedChannelId' => $storedChannelId,
                    'createdBefore' => $createdBefore,
                    'resolvedCreated' => $saved instanceof Channel ? ((bool) $saved->created) : false,
                ];

                if ($resolvedId !== $originalId) {
                    $this->dupeChLog('warning', 'update-save returned different channel id', $fields);
                } else {
                    $this->dupeChLog('info', 'update-save settled', $fields);
                }

                return $saved;
            },
            function ($error) use ($originalId, $runId, $territory, $storedChannelId, $createdBefore) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->dupeChLog('error', 'update-save rejected', [
                    'runId' => $runId,
                    'territoryId' => $territory->id,
                    'slug' => $territory->slug,
                    'channelId' => $originalId,
                    'storedChannelId' => $storedChannelId,
                    'createdBefore' => $createdBefore,
                    'error' => $reason,
                ]);

                return reject($error instanceof Throwable ? $error : new \RuntimeException($reason));
            },
        );
    }

    private function createTerritoryChannel(
        Guild $guild,
        Territory $territory,
        string $sectionId,
        string $runId,
        string $reason,
    ): PromiseInterface {
        $this->dupeChLog('info', 'intentional create', [
            'runId' => $runId,
            'kind' => 'territory',
            'entityId' => $territory->id,
            'slug' => $territory->slug,
            'sectionId' => $sectionId,
            'reason' => $reason,
            'storedChannelId' => $territory->discord_channel_id ?? 'null',
        ]);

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

        return $channel->save()->then(function (Channel $channel) use ($territory, $runId, $reason): Channel {
            try {
                $territory->discord_channel_id = $channel->id;
                $territory->save();
            } catch (Throwable $error) {
                $this->dupeChLog('warning', 'intentional create discord ok but db save failed', [
                    'runId' => $runId,
                    'kind' => 'territory',
                    'entityId' => $territory->id,
                    'slug' => $territory->slug,
                    'reason' => $reason,
                    'newChannelId' => $channel->id,
                    'error' => $error->getMessage(),
                ]);

                throw $error;
            }

            $this->dupeChLog('info', 'intentional create persisted', [
                'runId' => $runId,
                'kind' => 'territory',
                'entityId' => $territory->id,
                'slug' => $territory->slug,
                'reason' => $reason,
                'newChannelId' => $channel->id,
                'dbChannelId' => $territory->discord_channel_id,
            ]);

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

    private function syncTeamTaskerSubmissionsChannel(
        Guild $guild,
        Team $team,
        string $runId,
    ): PromiseInterface {
        return $this->doSyncTeamTaskerSubmissionsChannel($guild, $team, $runId)->then(
            fn () => null,
            function ($error) use ($team, $runId): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "[{$runId}] Failed to sync tasker submissions channel for team {$team->id} ({$team->name}): {$reason}"
                );

                return null;
            },
        );
    }

    private function doSyncTeamTaskerSubmissionsChannel(
        Guild $guild,
        Team $team,
        string $runId,
    ): PromiseInterface {
        if ($team->discord_section_id === null) {
            $this->logger()->warning(
                "[{$runId}] Team {$team->id} ({$team->name}) skipped; discord_section_id is not set"
            );

            return resolve(null);
        }

        $section = $guild->channels->get('id', $team->discord_section_id);
        if (! $this->isRegionSection($section)) {
            $this->logger()->warning(
                "[{$runId}] Team {$team->id} ({$team->name}) skipped; section {$team->discord_section_id} missing"
            );

            return resolve(null);
        }

        $createReason = 'null-id';

        if ($team->tasker_submissions_discord_channel_id !== null) {
            $channel = $guild->channels->get('id', $team->tasker_submissions_discord_channel_id);
            if ($this->isTerritoryChannel($channel)) {
                return resolve($channel);
            }

            $this->logger()->warning(
                "[{$runId}] Team {$team->id} tasker submissions channel {$team->tasker_submissions_discord_channel_id} missing; recreating"
            );
            $createReason = 'cache-miss';
            $team->tasker_submissions_discord_channel_id = null;
            $team->save();
        }

        return $this->createTaskerSubmissionsChannel(
            $guild,
            $team,
            $team->discord_section_id,
            $runId,
            $createReason,
        );
    }

    private function createTaskerSubmissionsChannel(
        Guild $guild,
        Team $team,
        string $sectionId,
        string $runId,
        string $reason,
    ): PromiseInterface {
        $this->dupeChLog('info', 'intentional create', [
            'runId' => $runId,
            'kind' => 'tasker',
            'entityId' => $team->id,
            'name' => 'tasker-submissions',
            'sectionId' => $sectionId,
            'reason' => $reason,
            'storedChannelId' => $team->tasker_submissions_discord_channel_id ?? 'null',
        ]);

        $channel = $guild->channels->create([
            'name' => 'tasker-submissions',
            'type' => Channel::TYPE_GUILD_TEXT,
            'parent_id' => $sectionId,
        ]);

        return $channel->save()->then(function (Channel $channel) use ($team, $runId, $reason): Channel {
            try {
                $team->tasker_submissions_discord_channel_id = $channel->id;
                $team->save();
            } catch (Throwable $error) {
                $this->dupeChLog('warning', 'intentional create discord ok but db save failed', [
                    'runId' => $runId,
                    'kind' => 'tasker',
                    'entityId' => $team->id,
                    'reason' => $reason,
                    'newChannelId' => $channel->id,
                    'error' => $error->getMessage(),
                ]);

                throw $error;
            }

            $this->dupeChLog('info', 'intentional create persisted', [
                'runId' => $runId,
                'kind' => 'tasker',
                'entityId' => $team->id,
                'reason' => $reason,
                'newChannelId' => $channel->id,
                'dbChannelId' => $team->tasker_submissions_discord_channel_id,
            ]);

            return $channel;
        });
    }

    private function syncTeamBankScreenshotsChannel(
        Guild $guild,
        Team $team,
        string $runId,
    ): PromiseInterface {
        return $this->doSyncTeamBankScreenshotsChannel($guild, $team, $runId)->then(
            fn () => null,
            function ($error) use ($team, $runId): null {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "[{$runId}] Failed to sync bank screenshots channel for team {$team->id} ({$team->name}): {$reason}"
                );

                return null;
            },
        );
    }

    private function doSyncTeamBankScreenshotsChannel(
        Guild $guild,
        Team $team,
        string $runId,
    ): PromiseInterface {
        if ($team->discord_section_id === null) {
            $this->logger()->warning(
                "[{$runId}] Team {$team->id} ({$team->name}) skipped bank screenshots channel; discord_section_id is not set"
            );

            return resolve(null);
        }

        $section = $guild->channels->get('id', $team->discord_section_id);
        if (! $this->isRegionSection($section)) {
            $this->logger()->warning(
                "[{$runId}] Team {$team->id} ({$team->name}) skipped bank screenshots channel; section {$team->discord_section_id} missing"
            );

            return resolve(null);
        }

        $createReason = 'null-id';

        if ($team->bank_screenshots_discord_channel_id !== null) {
            $channel = $guild->channels->get('id', $team->bank_screenshots_discord_channel_id);
            if ($this->isTerritoryChannel($channel)) {
                return resolve($channel);
            }

            $this->logger()->warning(
                "[{$runId}] Team {$team->id} bank screenshots channel {$team->bank_screenshots_discord_channel_id} missing; recreating"
            );
            $createReason = 'cache-miss';
            $team->bank_screenshots_discord_channel_id = null;
            $team->save();
        }

        return $this->createBankScreenshotsChannel(
            $guild,
            $team,
            $team->discord_section_id,
            $runId,
            $createReason,
        );
    }

    private function createBankScreenshotsChannel(
        Guild $guild,
        Team $team,
        string $sectionId,
        string $runId,
        string $reason,
    ): PromiseInterface {
        $this->dupeChLog('info', 'intentional create', [
            'runId' => $runId,
            'kind' => 'bank',
            'entityId' => $team->id,
            'name' => 'bank-screenshots',
            'sectionId' => $sectionId,
            'reason' => $reason,
            'storedChannelId' => $team->bank_screenshots_discord_channel_id ?? 'null',
        ]);

        $channel = $guild->channels->create([
            'name' => 'bank-screenshots',
            'type' => Channel::TYPE_GUILD_TEXT,
            'parent_id' => $sectionId,
        ]);

        return $channel->save()->then(function (Channel $channel) use ($team, $runId, $reason): Channel {
            try {
                $team->bank_screenshots_discord_channel_id = $channel->id;
                $team->save();
            } catch (Throwable $error) {
                $this->dupeChLog('warning', 'intentional create discord ok but db save failed', [
                    'runId' => $runId,
                    'kind' => 'bank',
                    'entityId' => $team->id,
                    'reason' => $reason,
                    'newChannelId' => $channel->id,
                    'error' => $error->getMessage(),
                ]);

                throw $error;
            }

            $this->dupeChLog('info', 'intentional create persisted', [
                'runId' => $runId,
                'kind' => 'bank',
                'entityId' => $team->id,
                'reason' => $reason,
                'newChannelId' => $channel->id,
                'dbChannelId' => $team->bank_screenshots_discord_channel_id,
            ]);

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

    /**
     * @param  array<string, bool|float|int|string|null>  $fields
     */
    private function dupeChLog(string $level, string $event, array $fields = []): void {
        $parts = ["[DUPE-CH] {$event}"];

        foreach ($fields as $key => $value) {
            if (is_bool($value)) {
                $formatted = $value ? '1' : '0';
            } elseif ($value === null) {
                $formatted = 'null';
            } else {
                $formatted = str_replace(' ', '_', (string) $value);
            }

            $parts[] = "{$key}={$formatted}";
        }

        $message = implode(' ', $parts);

        match ($level) {
            'warning' => $this->logger()->warning($message, $fields),
            'error' => $this->logger()->error($message, $fields),
            default => $this->logger()->info($message, $fields),
        };
    }

    /**
     * @param  array<string, bool|float|int|string|null>  $fields
     */
    private function dupeChObserveCreatedAfter(
        PromiseInterface $promise,
        Channel $channel,
        string $runId,
        string $event,
        array $fields,
    ): PromiseInterface {
        return $promise->then(
            function ($result) use ($channel, $runId, $event, $fields) {
                $this->dupeChLog('info', $event, array_merge($fields, [
                    'runId' => $runId,
                    'createdAfter' => (bool) $channel->created,
                ]));

                return $result;
            },
            function ($error) use ($channel, $runId, $event, $fields) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->dupeChLog('error', "{$event} rejected", array_merge($fields, [
                    'runId' => $runId,
                    'createdAfter' => (bool) $channel->created,
                    'error' => $reason,
                ]));

                return reject($error instanceof Throwable ? $error : new \RuntimeException($reason));
            },
        );
    }
}

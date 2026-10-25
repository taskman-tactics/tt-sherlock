<?php

namespace App\Tasks;

use App\Enums\Discord\KnownServer;
use App\Models\Region;
use App\Models\Territory;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Guild\Guild;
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
        foreach (Territory::with('region')->get() as $territory) {
            yield $this->syncTerritory($guild, $territory);
            $territoriesSynced++;
        }

        $this->logger()->info("Synced {$regionsSynced} regions and {$territoriesSynced} territories");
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
        $channel = $guild->channels->create([
            'name' => $territory->slug,
            'type' => Channel::TYPE_GUILD_TEXT,
            'parent_id' => $sectionId,
        ]);

        return $channel->save()->then(function (Channel $channel) use ($territory): Channel {
            $territory->discord_channel_id = $channel->id;
            $territory->save();

            return $channel;
        });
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

<?php

namespace App\Tasks;

use App\Enums\Discord\KnownChannel;
use App\Enums\Discord\KnownEntity;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownRootEntity;
use App\Enums\Discord\KnownServer;
use App\Enums\Discord\KnownServerEntity;
use App\Enums\Discord\KnownUser;
use App\Models\Team;
use Discord\Parts\Channel\Channel;
use Illuminate\Support\Collection;
use Laracord\Tasks\Task;

class ConfigCheckTask extends Task {
    protected int $interval = 5;

    public function handle(): void {
        $this->checkConfig();
        $this->checkDiscordEntitiesExist();
        $this->checkTeamSections();

        $this->logger()->info('Configuration validated; all Discord entities exist!');

        $this->stop();
    }

    public function checkConfig(): void {
        $missing = $this->missingDiscordConfig();

        if (! $missing->isEmpty()) {
            $this->logger()->error('Boot aborted: missing Discord configuration.');
            $this->console()->table(
                ['Type', 'Name', 'Config Key'],
                $missing->all(),
            );

            $this->bot()->shutdown();
        }
    }

    public function checkDiscordEntitiesExist(): void {
        $errors = $this->invalidDiscordEntities();

        if (! $errors->isEmpty()) {
            $this->logger()->error('Boot aborted: Discord configuration does not match live entities.');
            $this->console()->table(
                ['Type', 'Name', 'ID', 'Error'],
                $errors->all(),
            );

            $this->bot()->shutdown();
        }
    }

    public function checkTeamSections(): void {
        $errors = $this->invalidTeamSections();

        if (! $errors->isEmpty()) {
            $this->logger()->error('Boot aborted: team Discord sections are missing or invalid.');
            $this->console()->table(
                ['Team', 'Section ID', 'Error'],
                $errors->all(),
            );

            $this->bot()->shutdown();
        }
    }

    /**
     * @return Collection<int, array{string, string, string}>
     */
    protected function missingDiscordConfig(): Collection {
        /** @var Collection<int, array{string, string, string}> $missing */
        $missing = collect([
            ...KnownUser::cases(),
            ...KnownServer::cases(),
            ...KnownRole::cases(),
            ...KnownChannel::cases(),
        ])
            ->filter(static fn (KnownEntity $entity) => $entity->getId() === null)
            ->map(static fn (KnownEntity $entity) => [
                class_basename($entity),
                $entity->value,
                $entity->getConfigKey(),
            ]);

        return $missing;
    }

    /**
     * @return Collection<int, array{string, string, string, string}>
     */
    protected function invalidDiscordEntities(): Collection {
        $discord = $this->discord();

        /** @var Collection<int, array{string, string, string, string}> $errors */
        $errors = collect([...KnownUser::cases(), ...KnownServer::cases()])
            ->filter(static fn (KnownRootEntity $entity) => ! $entity->exists($discord))
            ->map(static fn (KnownRootEntity $entity) => [
                class_basename($entity),
                $entity->value,
                $entity->getId(),
                'not found',
            ]);

        $errors = $errors->merge(
            collect(KnownUser::cases())
                ->filter(static fn (KnownUser $user) => $user->exists($discord))
                ->filter(static fn (KnownUser $user) => $user->getServer()->exists($discord))
                ->filter(static fn (KnownUser $user) => ! $user->existsInServer($discord))
                ->map(static fn (KnownUser $user) => [
                    class_basename($user),
                    $user->value,
                    $user->getId(),
                    'not found in '.$user->getServer()->value,
                ]),
        );

        return $errors->merge(
            collect([...KnownRole::cases(), ...KnownChannel::cases()])
                ->filter(static fn (KnownServerEntity $entity) => $entity->getServer()->exists($discord))
                ->filter(static fn (KnownServerEntity $entity) => ! $entity->existsInServer($discord))
                ->map(static fn (KnownServerEntity $entity) => [
                    class_basename($entity),
                    $entity->value,
                    $entity->getId(),
                    'not found in '.$entity->getServer()->value,
                ]),
        );
    }

    /**
     * @return Collection<int, array{string, string, string}>
     */
    protected function invalidTeamSections(): Collection {
        $guild = KnownServer::TaskmanTactics->getObject();

        /** @var Collection<int, array{string, string, string}> $errors */
        $errors = collect();

        foreach (Team::query()->orderBy('id')->get(['id', 'name', 'discord_section_id']) as $team) {
            if ($team->discord_section_id === null || $team->discord_section_id === '') {
                $errors->push([$team->name, '—', 'discord_section_id not set']);

                continue;
            }

            if (! $guild) {
                $errors->push([$team->name, $team->discord_section_id, 'guild unavailable']);

                continue;
            }

            $section = $guild->channels->get('id', $team->discord_section_id);
            if (! $section instanceof Channel || $section->type !== Channel::TYPE_GUILD_CATEGORY) {
                $errors->push([$team->name, $team->discord_section_id, 'section not found']);
            }
        }

        return $errors;
    }
}

<?php

namespace App;

use App\Enums\Discord\KnownChannel;
use App\Enums\Discord\KnownEntity;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownRootEntity;
use App\Enums\Discord\KnownServer;
use App\Enums\Discord\KnownServerEntity;
use App\Enums\Discord\KnownUser;
use Illuminate\Support\Collection;
use JetBrains\PhpStorm\NoReturn;
use Laracord\Laracord;

class Bot extends Laracord {
    public function beforeBoot(): void {
        $this->checkMissingConfig();
    }

    public function afterBoot(): void {
        $this->checkInvalidDiscordEntities();
    }

    public function checkMissingConfig(): void {
        $missing = $this->missingDiscordConfig();

        if (! $missing->isEmpty()) {
            $this->console()->error('Boot aborted: missing Discord configuration.');
            $this->console()->table(
                ['<fg=blue>Type</>', '<fg=blue>Name</>', '<fg=blue>Config Key</>'],
                $missing,
            );

            $this->abortBoot();
        }
    }

    public function checkInvalidDiscordEntities(): void {
        $errors = $this->invalidDiscordEntities();

        if (! $errors->isEmpty()) {
            $this->console()->error('Boot aborted: Discord configuration does not match live entities.');
            $this->console()->table(
                ['<fg=blue>Type</>', '<fg=blue>Name</>', '<fg=blue>ID</>', '<fg=blue>Error</>'],
                $errors,
            );

            $this->abortBoot();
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

    #[NoReturn]
    public function abortBoot(): void {
        $this->httpServer()?->shutdown();
        $this->discord()?->close();
        exit(1);
    }
}

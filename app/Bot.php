<?php

namespace App;

use App\Enums\Discord\KnownChannel;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownServer;
use App\Enums\Discord\KnownUser;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Guild\Guild;
use Discord\Parts\Guild\Role;
use Discord\Parts\User\User;
use Laracord\Laracord;

class Bot extends Laracord {
    public function beforeBoot(): void {
        $missing = $this->missingDiscordConfig();

        if ($missing === []) {
            return;
        }

        $this->console()->error('Boot aborted: missing Discord configuration.');
        $this->console()->table(
            ['<fg=blue>Type</>', '<fg=blue>Name</>', '<fg=blue>Config Key</>'],
            $missing,
        );

        exit(1);
    }

    public function afterBoot(): void {
        $errors = $this->invalidDiscordEntities();

        if ($errors === []) {
            return;
        }

        $this->console()->error('Boot aborted: Discord configuration does not match live entities.');
        $this->console()->table(
            ['<fg=blue>Type</>', '<fg=blue>Name</>', '<fg=blue>ID</>', '<fg=blue>Error</>'],
            $errors,
        );

        $this->discord()->close();

        exit(1);
    }

    /**
     * @return list<list<string>>
     */
    protected function missingDiscordConfig(): array {
        $missing = [];

        foreach (KnownServer::cases() as $server) {
            if (blank($server->getId())) {
                $missing[] = ['Server', $server->value, $server->getConfigKey()];
            }

            foreach (KnownChannel::cases() as $channel) {
                if (blank($channel->getId($server))) {
                    $missing[] = ['Channel', $channel->value, $channel->getConfigKey($server)];
                }
            }

            foreach (KnownRole::cases() as $role) {
                if (blank($role->getId($server))) {
                    $missing[] = ['Role', $role->value, $role->getConfigKey($server)];
                }
            }
        }

        foreach (KnownUser::cases() as $user) {
            if (blank($user->getId())) {
                $missing[] = ['User', $user->value, $user->getConfigKey()];
            }
        }

        return $missing;
    }

    /**
     * @return list<list<string>>
     */
    protected function invalidDiscordEntities(): array {
        $errors = [];
        $discord = $this->discord();

        foreach (KnownServer::cases() as $server) {
            $guildId = $server->getId();
            $guild = $discord->guilds->get('id', $guildId);

            if (! $guild instanceof Guild) {
                $errors[] = ['Server', $server->value, (string) $guildId, 'guild not found'];

                continue;
            }

            foreach (KnownChannel::cases() as $channel) {
                $channelId = $channel->getId($server);
                $discordChannel = $guild->channels->get('id', $channelId);

                if (! $discordChannel instanceof Channel) {
                    $errors[] = ['Channel', $channel->value, (string) $channelId, "not found on {$server->value}"];
                }
            }

            foreach (KnownRole::cases() as $role) {
                $roleId = $role->getId($server);
                $discordRole = $guild->roles->get('id', $roleId);

                if (! $discordRole instanceof Role) {
                    $errors[] = ['Role', $role->value, (string) $roleId, "not found on {$server->value}"];
                }
            }
        }

        foreach (KnownUser::cases() as $user) {
            $userId = $user->getId();

            if ($this->discordUserExists((string) $userId)) {
                continue;
            }

            $errors[] = ['User', $user->value, (string) $userId, 'user not found'];
        }

        return $errors;
    }

    protected function discordUserExists(string $userId): bool {
        return $this->discord()->users->get('id', $userId) instanceof User;
    }
}

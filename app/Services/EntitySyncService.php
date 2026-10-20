<?php

namespace App\Services;

use App\Enums\Discord\KnownChannel;
use App\Enums\Discord\KnownRole;
use App\Enums\Discord\KnownServer;
use App\Enums\PlayerRank;
use App\Enums\PlayerType;
use App\Laracord\Services\Service;
use App\Models\Admin;
use App\Models\Player;
use App\Models\Team;
use Discord\Builders\MessageBuilder;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Guild\Guild;
use Discord\Parts\Guild\Role;
use Discord\Parts\User\Member;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laracord\Laracord;

class EntitySyncService extends Service {
    private const int MAX_MESSAGE_LENGTH = 2000;

    protected int $interval = 60;

    private Collection $queuedWarnings;

    public function __construct(Laracord $bot) {
        parent::__construct($bot);

        $this->queuedWarnings = collect();
    }

    public function handle(): void {
        // Debug
        $memberCount = KnownServer::TaskmanTactics->getObject()->member_count;
        $this->console->log("Member count: {$memberCount}");

        [$updatedAdmins, $deletedAdmins] = $this->syncAdmins();
        [$updatedTeams, $deletedTeams] = $this->syncTeams();
        [$updatedPlayers, $deletedPlayers] = $this->syncPlayers();

        $this->sendQueuedWarnings();

        $this->console->log(
            "Synced {$updatedAdmins} / {$updatedTeams} / {$updatedPlayers} admins/teams/players;"
            . " deleted {$deletedAdmins} / {$deletedTeams} / {$deletedPlayers}"
        );
    }

    /**
     * @return array{int, int}
     */
    private function syncAdmins(): array {
        $server = KnownServer::TaskmanTactics;

        $guild = $server->getObject();
        if (! $guild instanceof Guild) {
            $this->console()->error("Couldn't get guild object for server {$server->value}");
            return [0, 0];
        }

        $updatedAdmins = collect();
        foreach ($guild->members as $member) {
            if (! $member instanceof Member) {
                $this->console()->warn("Couldn't get member object");
                continue;
            }

            if ($this->syncAdmin($member)) {
                $updatedAdmins->push($member->id);
            }
        }

        $updatedCount = $updatedAdmins->count();
        $deletedCount = Admin::whereNotNull('discord_user_id')
            ->whereNotIn('discord_user_id', $updatedAdmins)
            ->delete();

        return [$updatedCount, $deletedCount];
    }

    /**
     * @return array{int, int}
     */
    private function syncTeams(): array {
        $updatedCount = 0;

        foreach (KnownRole::teams() as $knownRole) {
            $role = $knownRole->getObjectInServer();
            if (! $role instanceof Role) {
                $this->console()->warn("Couldn't get role object for team role {$knownRole->value}");

                continue;
            }

            $this->syncTeam($role);
            $updatedCount++;
        }

        return [$updatedCount, 0];
    }

    /**
     * @return array{int, int}
     */
    private function syncPlayers(): array {
        $server = KnownServer::TaskmanTactics;

        $guild = $server->getObject();
        if (! $guild instanceof Guild) {
            $this->console()->error("Couldn't get guild object for server {$server->value}");
            return [0, 0];
        }

        $updatedPlayers = collect();
        foreach ($guild->members as $member) {
            if (! $member instanceof Member) {
                $this->console()->warn("Couldn't get member object");
                continue;
            }

            if ($this->syncPlayer($member)) {
                $updatedPlayers->push($member->id);
            }
        }

        $updatedCount = $updatedPlayers->count();
        $deletedCount = Player::whereNotIn('discord_id', $updatedPlayers)
            ->delete();

        return [$updatedCount, $deletedCount];
    }

    public function syncAdmin(Member $member): bool {
        if ($this->memberHasRoles($member, [KnownRole::Admin->getId()])->isEmpty()) {
            return false;
        }

        $admin = Admin::withTrashed()
            ->firstOrNew([
                'discord_user_id' => $member->id,
            ]);

        $admin->name = $this->getMemberName($member);
        $admin->avatar_url = $this->getMemberAvatar($member);

        if (! $admin->exists) {
            $admin->password = Str::password();
        }

        if ($admin->trashed()) {
            $admin->restore();
        }

        $admin->save();

        return true;
    }

    private function syncTeam(Role $role): void
    {
        $team = Team::firstOrNew([
            'discord_role_id' => $role->id,
        ]);

        $team->fill([
            'name' => $role->name,
            'color' => sprintf('#%06X', $role->colors->primary_color),
        ]);

        $team->save();
    }

    public function syncPlayer(Member $member): bool {
        $playerRoles = $this->getPlayerRoles($member);
        if ($playerRoles === false) {
            return false;
        }

        [$teamRole, $typeRole, $rankRole] = $playerRoles;
        $team = Team::where('discord_role_id', $teamRole->id)
            ->firstOrFail();

        $player = Player::withTrashed()
            ->firstOrNew([
                'discord_id' => $member->id,
            ]);

        $player->team_id = $team->id;
        $player->name = $this->getMemberName($member);
        $player->avatar_url = $this->getMemberAvatar($member);
        $player->type = $this->getPlayerType($typeRole);
        $player->rank = $this->getPlayerRank($rankRole);

        if ($player->trashed()) {
            $player->restore();
        }

        $player->save();

        return true;
    }

    /**
     * @return false|list<Role, Role, ?Role>
     */
    public function getPlayerRoles(Member $member): false|array {
        $hasWarnings = false;

        $teamRoleIds = collect(KnownRole::teams())
            ->map(fn($teamRole) => $teamRole->getId())
            ->toArray();
        $teamRoles = $this->memberHasRoles($member, $teamRoleIds);
        if (count($teamRoles) !== 1) {
            if (count($teamRoles) === 0) {
                return false;
            }

            if (count($teamRoles) >= 2) {
                $this->queueManyRolesWarning($member, $teamRoles);
            }

            $hasWarnings = true;
        }

        $typeRoles = $this->memberHasRoles($member, [KnownRole::Contestant->getId(), KnownRole::Tasker->getId()]);
        if (count($typeRoles) !== 1) {
            if (count($typeRoles) === 0) {
                $this->queueNoRolesWarning($member, collect([
                    KnownRole::Contestant->getObjectInServer(),
                    KnownRole::Tasker->getObjectInServer()
                ]));
            } else {
                $this->queueManyRolesWarning($member, $typeRoles);
            }

            $hasWarnings = true;
        }

        $rankRoles = $this->memberHasRoles($member, [KnownRole::Captain->getId(), KnownRole::Lieutenant->getId()]);
        if (count($rankRoles) >= 2) {
            $this->queueManyRolesWarning($member, $rankRoles);

            $hasWarnings = true;
        }

        if ($hasWarnings) {
            return false;
        }

        return [
            $teamRoles->first(),
            $typeRoles->first(),
            $rankRoles->first(),
        ];
    }

    /**
     * @param  list<string>  $roleIds
     * @return Collection<string, Role>
     */
    private function memberHasRoles(Member $member, array $roleIds): Collection {
        return collect($member->roles)
            ->filter(fn($role) => in_array($role->id, $roleIds));
    }

    private function getMemberName(Member $member): string {
        return $member->nick
            ?? $member->user->global_name
            ?? $member->user->username;
    }

    private function getMemberAvatar(Member $member): ?string {
        return $member->avatar
            ?? $member->user->avatar;
    }

    private function getPlayerType(Role $typeRole): PlayerType {
        return match ($typeRole->id) {
            KnownRole::Contestant->getId() => PlayerType::Contestant,
            KnownRole::Tasker->getId() => PlayerType::Tasker,
        };
    }

    private function getPlayerRank(?Role $rankRole): PlayerRank {
        return match ($rankRole?->id) {
            KnownRole::Captain->getId() => PlayerRank::Captain,
            KnownRole::Lieutenant->getId() => PlayerRank::Lieutenant,
            default => PlayerRank::Soldier
        };
    }

    /**
     * @param  Collection<int, Role>  $roles
     */
    private function queueNoRolesWarning(Member $member, Collection $roles): void {
        $mentionList = $roles->implode(fn (Role $role) => "<@&{$role->id}>", ' / ');

        $this->queueWarning($member, "must have one of: {$mentionList}");
    }

    /**
     * @param  Collection<int, Role>  $roles
     */
    private function queueManyRolesWarning(Member $member, Collection $roles): void {
        $mentionList = $roles->implode(fn (Role $role) => "<@&{$role->id}>", ' / ');

        $this->queueWarning($member, "must not have more than one of: {$mentionList}");
    }

    private function queueWarning(Member $member, string $message): void {
        /** @var Collection<string, string> $memberWarnings */
        $memberWarnings = $this->queuedWarnings->getOrPut($member->id, static fn () => collect());
        $memberWarnings->push($message);
    }

    private function sendQueuedWarnings(): void {
        if ($this->queuedWarnings->isEmpty()) {
            return;
        }

        $techMasterMention = KnownRole::TechMaster->getMention();
        $warningParts = $this->queuedWarnings->map(function (Collection $warnings, string $memberId) {
            $warningList = $warnings->implode(fn(string $warning) => "- {$warning}", PHP_EOL);
            return <<<EOT
                ### <@{$memberId}>
                {$warningList}
                EOT;
        });

        $headerPart = <<<EOT
            ## 🚨 **WARNING** 🚨
            {$techMasterMention}, the following players have issues with their setup:
            EOT;

        $messageChunks = collect([$headerPart, ...$warningParts])
            ->chunkWhile(fn (string $next, $_, Collection $chunk) =>
                $chunk->sum(strlen(...)) + strlen($next) + $chunk->count() < self::MAX_MESSAGE_LENGTH
            );

        $channel = KnownChannel::TechWarnings->getObjectInServer();
        foreach ($messageChunks as $messageChunk) {
            $message = MessageBuilder::new()
                ->setContent($messageChunk->join(PHP_EOL))
                ->setAllowedMentions(
                    AllowedMentions::none()
                        ->addRole(KnownRole::TechMaster->getId())
                );

            $channel->sendMessage($message);
        }

        $warningPlayerCount = $this->queuedWarnings->count();
        $warningCount = $this->queuedWarnings->flatten()->count();
        $this->console->warn("Found {$warningCount} problems in {$warningPlayerCount} players while syncing");

        $this->queuedWarnings = collect();
    }
}

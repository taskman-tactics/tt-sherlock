<?php

namespace App\SlashCommands;

use App\Game\Exceptions\TroopUnderflow;
use App\Laracord\Commands\SlashCommand;
use App\Models\Admin;
use App\Models\Team;
use App\SlashCommands\Concerns\AwardsTeamBalance;
use Discord\Parts\Permissions\Permission;
use Throwable;

class AwardTroopsCommand extends SlashCommand {
    use AwardsTeamBalance;

    protected $name = 'award-troops';

    protected $description = 'Manually award (or remove) troops for a team.';

    protected $permissions = [Permission::ADMINISTRATOR];

    protected function awardNoun(): string {
        return 'troops';
    }

    protected function modalTitle(): string {
        return 'Award troops';
    }

    protected function deniedMessage(): string {
        return 'Only admins can award troops.';
    }

    protected function performAward(Team $team, int $amount, Admin $by, ?string $notes): int {
        return $this->coordinator()->awardTroopsManually($team, $amount, $by, $notes);
    }

    protected function underflowMessage(Team $team, int $available): string {
        return "{$team->name} only has {$available} troops; that award would go below zero.";
    }

    protected function isUnderflow(Throwable $error): bool {
        return $error instanceof TroopUnderflow;
    }

    protected function availableBalance(Team $team): int {
        return (int) $team->troops;
    }
}

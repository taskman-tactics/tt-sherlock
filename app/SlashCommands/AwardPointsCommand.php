<?php

namespace App\SlashCommands;

use App\Game\Exceptions\PointsUnderflow;
use App\Laracord\Commands\SlashCommand;
use App\Models\Admin;
use App\Models\Team;
use App\SlashCommands\Concerns\AwardsTeamBalance;
use Discord\Parts\Permissions\Permission;
use Throwable;

class AwardPointsCommand extends SlashCommand {
    use AwardsTeamBalance;

    protected $name = 'award-points';

    protected $description = 'Manually award (or remove) points for a team.';

    protected $permissions = [Permission::ADMINISTRATOR];

    protected function awardNoun(): string {
        return 'points';
    }

    protected function modalTitle(): string {
        return 'Award points';
    }

    protected function deniedMessage(): string {
        return 'Only admins can award points.';
    }

    protected function performAward(Team $team, int $amount, Admin $by, ?string $notes): int {
        return $this->coordinator()->awardPointsManually($team, $amount, $by, $notes);
    }

    protected function underflowMessage(Team $team, int $available): string {
        return "{$team->name} only has {$available} points; that award would go below zero.";
    }

    protected function isUnderflow(Throwable $error): bool {
        return $error instanceof PointsUnderflow;
    }

    protected function availableBalance(Team $team): int {
        return (int) $team->points;
    }
}

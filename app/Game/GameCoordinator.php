<?php

namespace App\Game;

use App\Enums\PlayerType;
use App\Enums\PointsAwardReason;
use App\Enums\ReinforcementStatus;
use App\Enums\SubmissionStatus;
use App\Enums\TaskStrategy;
use App\Enums\TaskTier;
use App\Enums\TroopsAwardReason;
use App\Game\Combat\AttackSimulation;
use App\Game\Combat\AttackSimulator;
use App\Game\Events\AttackFailed;
use App\Game\Events\PointsAwarded;
use App\Game\Events\ReinforcementDispatched;
use App\Game\Events\ReinforcementReinforced;
use App\Game\Events\ReinforcementReturned;
use App\Game\Events\SubmissionApproved;
use App\Game\Events\SubmissionCreated;
use App\Game\Events\SubmissionRejected;
use App\Game\Events\SubmissionUpdated;
use App\Game\Events\TaskerSubmissionApproved;
use App\Game\Events\TaskerSubmissionCreated;
use App\Game\Events\TaskerSubmissionRejected;
use App\Game\Events\TerritoryCaptured;
use App\Game\Events\TroopsAwarded;
use App\Game\Events\TroopsDeserted;
use App\Game\Exceptions\InsufficientTroops;
use App\Game\Exceptions\InvalidPlayerType;
use App\Game\Exceptions\InvalidSubmissionStatus;
use App\Game\Exceptions\InvalidTaskerSubmissionPassive;
use App\Game\Exceptions\ModifierAttachmentNotFound;
use App\Game\Exceptions\PointsUnderflow;
use App\Game\Exceptions\TerritoryAlreadyHeld;
use App\Game\Exceptions\TerritoryNotHeld;
use App\Game\Exceptions\TroopUnderflow;
use App\Models\Admin;
use App\Models\Capture;
use App\Models\Modifier;
use App\Models\Player;
use App\Models\Reinforcement;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskerSubmission;
use App\Models\Team;
use App\Models\Territory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GameCoordinator {
    public const int REINFORCEMENT_TROOPS_PER_SIZE = 10;

    public const int REINFORCEMENT_GRACE_MINUTES = 15;

    public const int REINFORCEMENT_INTERVAL_HOURS = 6;

    public function __construct(
        private readonly AttackSimulator $attackSimulator,
    ) {}

    public static function reinforcementTroopCost(int $size): int {
        return $size * self::REINFORCEMENT_TROOPS_PER_SIZE;
    }

    public function createSubmission(
        Player $player,
        Task $task,
        string $screenshotUrl,
        ?string $notes = null,
    ): Submission {
        $this->ensurePlayerType($player, PlayerType::Contestant);

        $player->loadMissing('team');
        $task->loadMissing('activity.territory');

        $territory = $task->activity->territory;
        $team = $player->team;

        if (
            $team !== null
            && $territory->captured_by_team_id !== null
            && (int) $territory->captured_by_team_id === (int) $team->id
        ) {
            throw new TerritoryAlreadyHeld(null, $territory, $team);
        }

        $submission = new Submission([
            'status' => SubmissionStatus::Pending,
            'discord_thread_id' => null,
            'task_id' => $task->id,
            'submitted_by' => $player->id,
            'notes' => $notes,
            'screenshot_url' => $screenshotUrl,
        ]);

        $submission->setRelation('task', $task);
        $submission->setRelation('submittedBy', $player);
        $submission->setRelation('modifiers', collect());
        $submission->save();

        event(new SubmissionCreated($submission));

        return $submission;
    }

    public function createTaskerSubmission(
        Player $player,
        TaskTier $tier,
        string $taskName,
        bool $isPassive,
        string $screenshotUrl,
        ?string $notes = null,
    ): TaskerSubmission {
        $this->ensurePlayerType($player, PlayerType::Tasker);
        $this->ensureValidTaskerPassive($tier, $isPassive);

        $submission = new TaskerSubmission([
            'status' => SubmissionStatus::Pending,
            'tier' => $tier,
            'task_name' => $taskName,
            'is_passive' => $isPassive,
            'discord_thread_id' => null,
            'submitted_by' => $player->id,
            'notes' => $notes,
            'screenshot_url' => $screenshotUrl,
        ]);

        $submission->setRelation('submittedBy', $player);
        $submission->save();

        event(new TaskerSubmissionCreated($submission));

        return $submission;
    }

    public function approveTaskerSubmission(TaskerSubmission $submission, Admin $admin): TaskerSubmission {
        $submission->loadMissing('submittedBy.team');

        return DB::transaction(function () use ($submission, $admin): TaskerSubmission {
            /** @var TaskerSubmission $lockedSubmission */
            $lockedSubmission = TaskerSubmission::query()
                ->with(['submittedBy.team', 'approvedBy'])
                ->lockForUpdate()
                ->findOrFail($submission->id);

            $this->ensurePending($lockedSubmission);

            $player = $lockedSubmission->submittedBy;
            $team = $player?->team;
            if ($player === null || $team === null) {
                throw new \RuntimeException(
                    "Tasker submission #{$lockedSubmission->id} is missing a submitter team.",
                );
            }

            $lockedSubmission->status = SubmissionStatus::Approved;
            $lockedSubmission->approved_by = $admin->id;
            $lockedSubmission->approved_at = now();
            $lockedSubmission->save();
            $lockedSubmission->setRelation('approvedBy', $admin);

            $this->awardTroopsForTaskCompletion(
                $team,
                $player,
                $lockedSubmission->task_name,
                $lockedSubmission->tier->getTroops((bool) $lockedSubmission->is_passive),
                $admin,
            );

            event(new TaskerSubmissionApproved($lockedSubmission, $admin));

            return $lockedSubmission->fresh([
                'approvedBy',
                'submittedBy.team',
            ]) ?? $lockedSubmission;
        });
    }

    public function rejectTaskerSubmission(TaskerSubmission $submission, Admin $admin): TaskerSubmission {
        return DB::transaction(function () use ($submission, $admin): TaskerSubmission {
            /** @var TaskerSubmission $lockedSubmission */
            $lockedSubmission = TaskerSubmission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);

            $this->ensurePending($lockedSubmission);

            $lockedSubmission->status = SubmissionStatus::Rejected;
            $lockedSubmission->approved_by = $admin->id;
            $lockedSubmission->approved_at = now();
            $lockedSubmission->save();
            $lockedSubmission->setRelation('approvedBy', $admin);

            event(new TaskerSubmissionRejected($lockedSubmission, $admin));

            return $lockedSubmission->fresh([
                'approvedBy',
                'submittedBy',
            ]) ?? $lockedSubmission;
        });
    }

    public function awardTroopsForTaskCompletion(
        Team $team,
        Player $player,
        string $taskName,
        int $amount,
        Admin $awardedBy,
    ): int {
        /** @var Team $lockedTeam */
        $lockedTeam = Team::query()
            ->lockForUpdate()
            ->findOrFail($team->id);

        $lockedTeam->increment('troops', $amount);
        $lockedTeam->refresh();

        event(new TroopsAwarded(
            team: $lockedTeam,
            player: $player,
            taskName: $taskName,
            amount: $amount,
            newTotal: (int) $lockedTeam->troops,
            reason: TroopsAwardReason::TaskCompleted,
            awardedBy: $awardedBy,
        ));

        return $amount;
    }

    public function awardTroopsManually(
        Team $team,
        int $amount,
        Admin $by,
        ?string $notes = null,
    ): int {
        if ($amount === 0) {
            throw new InvalidArgumentException('Manual troop award amount must be non-zero.');
        }

        return DB::transaction(function () use ($team, $amount, $by, $notes): int {
            /** @var Team $lockedTeam */
            $lockedTeam = Team::query()
                ->lockForUpdate()
                ->findOrFail($team->id);

            $available = (int) $lockedTeam->troops;

            if ($amount < 0 && $available + $amount < 0) {
                throw new TroopUnderflow($lockedTeam, $amount, $available);
            }

            $lockedTeam->increment('troops', $amount);
            $lockedTeam->refresh();

            event(new TroopsAwarded(
                team: $lockedTeam,
                player: null,
                taskName: null,
                amount: $amount,
                newTotal: (int) $lockedTeam->troops,
                reason: TroopsAwardReason::Manual,
                awardedBy: $by,
                notes: $notes,
            ));

            return $amount;
        });
    }

    public function awardPointsManually(
        Team $team,
        int $amount,
        Admin $by,
        ?string $notes = null,
    ): int {
        if ($amount === 0) {
            throw new InvalidArgumentException('Manual points award amount must be non-zero.');
        }

        return DB::transaction(function () use ($team, $amount, $by, $notes): int {
            /** @var Team $lockedTeam */
            $lockedTeam = Team::query()
                ->lockForUpdate()
                ->findOrFail($team->id);

            $available = (int) $lockedTeam->points;

            if ($amount < 0 && $available + $amount < 0) {
                throw new PointsUnderflow($lockedTeam, $amount, $available);
            }

            $lockedTeam->increment('points', $amount);
            $lockedTeam->refresh();

            event(new PointsAwarded(
                team: $lockedTeam,
                points: $amount,
                territory: null,
                captureNumber: null,
                reason: PointsAwardReason::Manual,
                newTotal: (int) $lockedTeam->points,
                awardedBy: $by,
                notes: $notes,
            ));

            return $amount;
        });
    }

    public function approveSubmission(Submission $submission, Admin $admin): ApproveSubmissionResult {
        $submission->loadMissing([
            'task.activity.territory',
            'modifiers',
            'submittedBy.team',
        ]);

        $this->ensurePending($submission);

        $territory = $this->territoryFor($submission);
        $team = $submission->submittedBy->team;

        $this->ensureNotHeldByTeam($submission, $territory, $team);

        $attack = $this->attackSimulator->simulate($submission->task, $submission->modifiers);

        return DB::transaction(function () use ($submission, $admin, $attack, $team): ApproveSubmissionResult {
            /** @var Submission $lockedSubmission */
            $lockedSubmission = Submission::query()
                ->with([
                    'task.activity.territory', 'modifiers', 'submittedBy.team', 'approvedBy',
                ])
                ->lockForUpdate()
                ->findOrFail($submission->id);

            $this->ensurePending($lockedSubmission);

            /** @var Territory $lockedTerritory */
            $lockedTerritory = Territory::query()
                ->lockForUpdate()
                ->findOrFail($this->territoryFor($lockedSubmission)->id);

            $this->ensureNotHeldByTeam($lockedSubmission, $lockedTerritory, $team);

            /** @var Team $lockedTeam */
            $lockedTeam = Team::query()
                ->lockForUpdate()
                ->findOrFail($team->id);

            $modifierTroopCost = (int) $lockedSubmission->modifiers->sum('troops_cost');
            $availableTroops = (int) $lockedTeam->troops;

            if ($availableTroops < $modifierTroopCost) {
                throw new InsufficientTroops($lockedTeam, $modifierTroopCost, $availableTroops);
            }

            if ($modifierTroopCost > 0) {
                $lockedTeam->decrement('troops', $modifierTroopCost);
                $lockedTeam->refresh();
            }

            $defenceBefore = (int) $lockedTerritory->current_hitpoints;
            $captured = $this->shouldCapture($attack, $defenceBefore, $lockedSubmission->task->strategy);
            $previousTeam = null;

            if ($captured) {
                $previousTeamId = $lockedTerritory->captured_by_team_id;
                $previousTeam = $previousTeamId !== null
                    ? Team::query()->find($previousTeamId)
                    : null;

                $lockedTerritory->captured_by_team_id = $lockedTeam->id;
                $lockedTerritory->captured_at = now();
                $lockedTerritory->current_hitpoints = (int) $lockedTerritory->base_hitpoints;
                $lockedTerritory->save();

                $defenceReducedBy = null;
                $defenceAfter = (int) $lockedTerritory->current_hitpoints;
            } else {
                $chip = $this->failChip($attack, $lockedSubmission->task->strategy);
                $lockedTerritory->current_hitpoints = $defenceBefore - $chip;
                $lockedTerritory->save();

                $defenceReducedBy = $chip;
                $defenceAfter = (int) $lockedTerritory->current_hitpoints;
            }

            $lockedSubmission->status = SubmissionStatus::Approved;
            $lockedSubmission->approved_by = $admin->id;
            $lockedSubmission->approved_at = now();
            $lockedSubmission->save();

            $lockedSubmission->setRelation('approvedBy', $admin);
            $lockedSubmission->task->activity->setRelation('territory', $lockedTerritory);

            if ($captured) {
                $pointsAwarded = $this->awardPointsForCapturingTerritory(
                    $lockedTeam,
                    $lockedTerritory,
                    $lockedSubmission,
                    $admin,
                );
                $lockedTeam->refresh();

                event(new TerritoryCaptured(
                    territory: $lockedTerritory,
                    team: $lockedTeam,
                    submission: $lockedSubmission,
                    attack: $attack,
                    defenceBefore: $defenceBefore,
                    pointsAwarded: $pointsAwarded,
                    previousTeam: $previousTeam,
                ));
            } else {
                event(new AttackFailed(
                    territory: $lockedTerritory,
                    submission: $lockedSubmission,
                    attack: $attack,
                    defenceBefore: $defenceBefore,
                    defenceReducedBy: $defenceReducedBy,
                    defenceAfter: $defenceAfter,
                ));
            }

            event(new SubmissionApproved($lockedSubmission, $admin, $attack));

            return new ApproveSubmissionResult(
                submission: $lockedSubmission->fresh([
                    'approvedBy',
                    'submittedBy.team',
                    'task.activity.territory',
                    'modifiers',
                ]) ?? $lockedSubmission,
                territory: $lockedTerritory->fresh() ?? $lockedTerritory,
                captured: $captured,
                attack: $attack,
                defenceReducedBy: $defenceReducedBy,
                defenceAfter: $defenceAfter,
            );
        });
    }

    public function rejectSubmission(Submission $submission, ?Admin $admin = null): Submission {
        return DB::transaction(function () use ($submission, $admin): Submission {
            /** @var Submission $lockedSubmission */
            $lockedSubmission = Submission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);

            $this->ensurePending($lockedSubmission);

            $lockedSubmission->status = SubmissionStatus::Rejected;
            $lockedSubmission->approved_by = $admin?->id;
            $lockedSubmission->approved_at = now();
            $lockedSubmission->save();

            $lockedSubmission->setRelation('approvedBy', $admin);

            event(new SubmissionRejected($lockedSubmission, $admin));

            return $lockedSubmission->fresh([
                'approvedBy',
                'submittedBy',
                'task.activity.territory',
                'modifiers',
            ]) ?? $lockedSubmission;
        });
    }

    public function addSubmissionModifier(
        Submission $submission,
        Modifier $modifier,
        Admin $admin,
    ): Submission {
        return DB::transaction(function () use ($submission, $modifier, $admin): Submission {
            /** @var Submission $lockedSubmission */
            $lockedSubmission = Submission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);

            $this->ensurePending($lockedSubmission);

            $lockedSubmission->modifiers()->attach($modifier->id);
            $lockedSubmission->unsetRelation('modifiers');
            $lockedSubmission->load([
                'modifiers',
                'task.activity.territory',
                'submittedBy',
                'approvedBy',
            ]);

            event(new SubmissionUpdated($lockedSubmission, $modifier, $admin));

            return $lockedSubmission;
        });
    }

    public function removeSubmissionModifier(
        Submission $submission,
        int $attachmentId,
        Admin $admin,
    ): Submission {
        return DB::transaction(function () use ($submission, $attachmentId, $admin): Submission {
            /** @var Submission $lockedSubmission */
            $lockedSubmission = Submission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);

            $this->ensurePending($lockedSubmission);

            $pivot = DB::table('modifier_submission')
                ->where('id', $attachmentId)
                ->where('submission_id', $lockedSubmission->id)
                ->first();

            if ($pivot === null) {
                throw new ModifierAttachmentNotFound($lockedSubmission, $attachmentId);
            }

            /** @var Modifier $modifier */
            $modifier = Modifier::query()->findOrFail($pivot->modifier_id);

            DB::table('modifier_submission')
                ->where('id', $attachmentId)
                ->where('submission_id', $lockedSubmission->id)
                ->delete();

            $lockedSubmission->unsetRelation('modifiers');
            $lockedSubmission->load([
                'modifiers',
                'task.activity.territory',
                'submittedBy',
                'approvedBy',
            ]);

            event(new SubmissionUpdated($lockedSubmission, $modifier, $admin));

            return $lockedSubmission;
        });
    }

    public function awardPointsForCapturingTerritory(
        Team $team,
        Territory $territory,
        Submission $submission,
        Admin $awardedBy,
    ): int {
        /** @var Team $lockedTeam */
        $lockedTeam = Team::query()
            ->lockForUpdate()
            ->findOrFail($team->id);

        $priorCaptures = Capture::query()
            ->where('team_id', $lockedTeam->id)
            ->where('territory_id', $territory->id)
            ->count();

        $captureNumber = $priorCaptures + 1;
        $points = max(1, 6 - $captureNumber);

        Capture::query()->create([
            'team_id' => $lockedTeam->id,
            'territory_id' => $territory->id,
            'submission_id' => $submission->id,
            'points_awarded' => $points,
        ]);

        $lockedTeam->increment('points', $points);
        $lockedTeam->refresh();

        event(new PointsAwarded(
            team: $lockedTeam,
            points: $points,
            territory: $territory,
            captureNumber: $captureNumber,
            reason: PointsAwardReason::TerritoryCaptured,
            newTotal: (int) $lockedTeam->points,
            awardedBy: $awardedBy,
        ));

        return $points;
    }

    public function dispatchReinforcement(Player $by, Territory $territory, int $size): Reinforcement {
        if ($size < 1) {
            throw new InvalidArgumentException('Reinforcement size must be at least 1.');
        }

        $by->loadMissing('team');
        $team = $by->team;

        if ($team === null) {
            throw new TerritoryNotHeld($territory, null);
        }

        $reinforcement = DB::transaction(function () use ($by, $territory, $size, $team): Reinforcement {
            /** @var Territory $lockedTerritory */
            $lockedTerritory = Territory::query()
                ->lockForUpdate()
                ->findOrFail($territory->id);

            if ((int) $lockedTerritory->captured_by_team_id !== (int) $team->id) {
                throw new TerritoryNotHeld($lockedTerritory, $team);
            }

            /** @var Team $lockedTeam */
            $lockedTeam = Team::query()
                ->lockForUpdate()
                ->findOrFail($team->id);

            $cost = self::reinforcementTroopCost($size);
            $available = (int) $lockedTeam->troops;

            if ($available < $cost) {
                throw new InsufficientTroops($lockedTeam, $cost, $available);
            }

            $lockedTeam->decrement('troops', $cost);
            $lockedTeam->refresh();

            $reinforcement = Reinforcement::query()->create([
                'status' => ReinforcementStatus::Dispatched,
                'team_id' => $lockedTeam->id,
                'territory_id' => $lockedTerritory->id,
                'size' => $size,
                'troops' => $cost,
                'dispatched_by' => $by->id,
                'arrives_at' => $this->reinforcementArrivesAt($lockedTerritory, $lockedTeam),
            ]);

            $reinforcement->setRelation('team', $lockedTeam);
            $reinforcement->setRelation('territory', $lockedTerritory);
            $reinforcement->setRelation('dispatchedBy', $by);

            event(new ReinforcementDispatched($reinforcement));

            return $reinforcement;
        });

        $this->checkForDispatchedReinforcements();

        return $reinforcement->fresh(['team', 'territory', 'dispatchedBy']) ?? $reinforcement;
    }

    public function reinforcementArrivesAt(Territory $territory, Team $team): Carbon {
        if ($this->territoryHasImmediateReinforcementGrace($territory, $team)) {
            return now()->subSecond();
        }

        return $this->nextReinforcementThreshold(now());
    }

    public function checkForDispatchedReinforcements(): void {
        $now = now();

        $this->processReinforcementThresholdsUpTo($now);

        Reinforcement::query()
            ->where('status', ReinforcementStatus::Dispatched)
            ->where('arrives_at', '<=', $now)
            ->orderBy('id')
            ->each(function (Reinforcement $reinforcement) use ($now): void {
                $this->resolveDispatchedReinforcement($reinforcement, $now);
            });
    }

    public function checkForPendingHoldingPoints(): void {
        $dueBefore = now()->subHours(8);

        Territory::query()
            ->whereNotNull('captured_by_team_id')
            ->whereNotNull('captured_at')
            ->orderBy('id')
            ->each(function (Territory $territory) use ($dueBefore): void {
                $baseline = $this->holdingPointsBaseline($territory);

                if ($baseline === null || $baseline->greaterThan($dueBefore)) {
                    return;
                }

                $this->awardHoldingPoints($territory);
            });
    }

    public function awardHoldingPoints(Territory $territory): int {
        return DB::transaction(function () use ($territory): int {
            /** @var Territory $lockedTerritory */
            $lockedTerritory = Territory::query()
                ->lockForUpdate()
                ->findOrFail($territory->id);

            if (
                $lockedTerritory->captured_by_team_id === null
                || $lockedTerritory->captured_at === null
            ) {
                return 0;
            }

            $baseline = $this->holdingPointsBaseline($lockedTerritory);
            $dueBefore = now()->subHours(8);

            if ($baseline === null || $baseline->greaterThan($dueBefore)) {
                return 0;
            }

            /** @var Team $lockedTeam */
            $lockedTeam = Team::query()
                ->lockForUpdate()
                ->findOrFail($lockedTerritory->captured_by_team_id);

            $points = $this->teamHoldsEntireRegion($lockedTeam, $lockedTerritory) ? 3 : 2;

            $lockedTeam->increment('points', $points);
            $lockedTeam->refresh();

            $lockedTerritory->last_awarded_points_at = $baseline->copy()->addHours(8);
            $lockedTerritory->save();

            event(new PointsAwarded(
                team: $lockedTeam,
                points: $points,
                territory: $lockedTerritory,
                captureNumber: null,
                reason: PointsAwardReason::TerritoryHeld,
                newTotal: (int) $lockedTeam->points,
                awardedBy: null,
            ));

            return $points;
        });
    }

    private function processReinforcementThresholdsUpTo(Carbon $now): void {
        $startsAt = Carbon::parse((string) config('taskman-tactics.event_starts_at'));

        if ($now->lessThan($startsAt)) {
            return;
        }

        $latestPast = $this->latestReinforcementThresholdAtOrBefore($now);
        $maxProcessed = Territory::query()->max('last_reinforcement_tick_processed_at');
        $bootstrapTo = $maxProcessed !== null
            ? Carbon::parse($maxProcessed)
            : $latestPast->copy()->subHours(self::REINFORCEMENT_INTERVAL_HOURS);

        Territory::query()
            ->whereNull('last_reinforcement_tick_processed_at')
            ->update(['last_reinforcement_tick_processed_at' => $bootstrapTo]);

        $cursor = Territory::query()->min('last_reinforcement_tick_processed_at');

        if ($cursor === null) {
            return;
        }

        $threshold = $this->nextReinforcementThreshold(Carbon::parse($cursor));

        while ($threshold->lessThanOrEqualTo($now)) {
            $this->resolveReinforcementThreshold($threshold);
            $threshold = $this->nextReinforcementThreshold($threshold);
        }
    }

    private function resolveReinforcementThreshold(Carbon $threshold): void {
        Territory::query()
            ->whereNotNull('captured_by_team_id')
            ->orderBy('id')
            ->each(function (Territory $territory) use ($threshold): void {
                $this->maybeDesertTroops($territory, $threshold);
            });

        Reinforcement::query()
            ->where('status', ReinforcementStatus::Dispatched)
            ->where('arrives_at', '<=', $threshold)
            ->orderBy('id')
            ->each(function (Reinforcement $reinforcement) use ($threshold): void {
                $this->resolveDispatchedReinforcement($reinforcement, $threshold);
            });

        Territory::query()
            ->where(function ($query) use ($threshold): void {
                $query
                    ->whereNull('last_reinforcement_tick_processed_at')
                    ->orWhere('last_reinforcement_tick_processed_at', '<', $threshold);
            })
            ->update(['last_reinforcement_tick_processed_at' => $threshold]);
    }

    private function maybeDesertTroops(Territory $territory, Carbon $threshold): void {
        DB::transaction(function () use ($territory, $threshold): void {
            /** @var Territory $lockedTerritory */
            $lockedTerritory = Territory::query()
                ->lockForUpdate()
                ->findOrFail($territory->id);

            if ($lockedTerritory->captured_by_team_id === null) {
                return;
            }

            if (
                $lockedTerritory->last_reinforcement_tick_processed_at !== null
                && $lockedTerritory->last_reinforcement_tick_processed_at->greaterThanOrEqualTo($threshold)
            ) {
                return;
            }

            $defenceBefore = (int) $lockedTerritory->current_hitpoints;
            $baseDefence = (int) $lockedTerritory->base_hitpoints;

            if ($defenceBefore <= $baseDefence) {
                return;
            }

            $windowStart = $threshold->copy()->subHours(self::REINFORCEMENT_INTERVAL_HOURS);

            if ($this->territoryHadApprovedSubmissionInWindow($lockedTerritory, $windowStart, $threshold)) {
                return;
            }

            $defenceAfter = $defenceBefore - 1;
            $lockedTerritory->current_hitpoints = $defenceAfter;
            $lockedTerritory->save();

            event(new TroopsDeserted(
                territory: $lockedTerritory,
                threshold: $threshold->copy(),
                defenceBefore: $defenceBefore,
                defenceAfter: $defenceAfter,
            ));
        });
    }

    private function territoryHadApprovedSubmissionInWindow(
        Territory $territory,
        Carbon $windowStart,
        Carbon $windowEnd,
    ): bool {
        return Submission::query()
            ->where('status', SubmissionStatus::Approved)
            ->whereNotNull('approved_at')
            ->where('approved_at', '>', $windowStart)
            ->where('approved_at', '<=', $windowEnd)
            ->whereHas('task.activity', function ($query) use ($territory): void {
                $query->where('territory_id', $territory->id);
            })
            ->exists();
    }

    private function resolveDispatchedReinforcement(Reinforcement $reinforcement, Carbon $asOf): void {
        DB::transaction(function () use ($reinforcement, $asOf): void {
            /** @var Reinforcement $lockedReinforcement */
            $lockedReinforcement = Reinforcement::query()
                ->lockForUpdate()
                ->findOrFail($reinforcement->id);

            if (
                $lockedReinforcement->status !== ReinforcementStatus::Dispatched
                || $lockedReinforcement->arrives_at === null
                || $lockedReinforcement->arrives_at->greaterThan($asOf)
            ) {
                return;
            }

            /** @var Territory $lockedTerritory */
            $lockedTerritory = Territory::query()
                ->lockForUpdate()
                ->findOrFail($lockedReinforcement->territory_id);

            /** @var Team $lockedTeam */
            $lockedTeam = Team::query()
                ->lockForUpdate()
                ->findOrFail($lockedReinforcement->team_id);

            if ((int) $lockedTerritory->captured_by_team_id === (int) $lockedTeam->id) {
                $newDefence = min(
                    (int) $lockedTerritory->current_hitpoints + (int) $lockedReinforcement->size,
                    (int) $lockedTerritory->max_hitpoints,
                );

                $lockedTerritory->current_hitpoints = $newDefence;
                $lockedTerritory->save();

                $lockedReinforcement->status = ReinforcementStatus::Reinforced;
                $lockedReinforcement->save();

                $lockedReinforcement->setRelation('team', $lockedTeam);
                $lockedReinforcement->setRelation('territory', $lockedTerritory);

                event(new ReinforcementReinforced(
                    reinforcement: $lockedReinforcement,
                    territory: $lockedTerritory,
                    newDefence: $newDefence,
                ));

                return;
            }

            $lockedTeam->increment('troops', (int) $lockedReinforcement->troops);
            $lockedTeam->refresh();

            $lockedReinforcement->status = ReinforcementStatus::Returned;
            $lockedReinforcement->save();

            $lockedReinforcement->setRelation('team', $lockedTeam);
            $lockedReinforcement->setRelation('territory', $lockedTerritory);

            event(new ReinforcementReturned(
                reinforcement: $lockedReinforcement,
                territory: $lockedTerritory,
                team: $lockedTeam,
            ));
        });
    }

    private function territoryHasImmediateReinforcementGrace(Territory $territory, Team $team): bool {
        if ((int) $territory->captured_by_team_id !== (int) $team->id) {
            return false;
        }

        $capturedAt = $territory->captured_at;

        if ($capturedAt === null) {
            return false;
        }

        $now = now();

        if ($capturedAt->greaterThan($now)) {
            return false;
        }

        if (! $capturedAt->greaterThan($now->copy()->subMinutes(self::REINFORCEMENT_GRACE_MINUTES))) {
            return false;
        }

        // Called before insert (preview and create attrs), so zero priors = first.
        return ! Reinforcement::query()
            ->where('territory_id', $territory->id)
            ->where('team_id', $team->id)
            ->where('created_at', '>=', $capturedAt)
            ->exists();
    }

    private function nextReinforcementThreshold(Carbon $after): Carbon {
        $startsAt = Carbon::parse((string) config('taskman-tactics.event_starts_at'));

        if ($after->lessThan($startsAt)) {
            return $startsAt->copy();
        }

        $seconds = self::REINFORCEMENT_INTERVAL_HOURS * 3600;
        $elapsed = $after->getTimestamp() - $startsAt->getTimestamp();
        $periods = intdiv($elapsed, $seconds) + 1;

        return $startsAt->copy()->addSeconds($periods * $seconds);
    }

    private function latestReinforcementThresholdAtOrBefore(Carbon $at): Carbon {
        $startsAt = Carbon::parse((string) config('taskman-tactics.event_starts_at'));

        if ($at->lessThan($startsAt)) {
            return $startsAt->copy();
        }

        $seconds = self::REINFORCEMENT_INTERVAL_HOURS * 3600;
        $elapsed = $at->getTimestamp() - $startsAt->getTimestamp();
        $periods = intdiv($elapsed, $seconds);

        return $startsAt->copy()->addSeconds($periods * $seconds);
    }

    private function holdingPointsBaseline(Territory $territory): ?Carbon {
        if ($territory->captured_at === null) {
            return null;
        }

        if (
            $territory->last_awarded_points_at !== null
            && $territory->last_awarded_points_at->greaterThan($territory->captured_at)
        ) {
            return $territory->last_awarded_points_at;
        }

        return $territory->captured_at;
    }

    private function teamHoldsEntireRegion(Team $team, Territory $territory): bool {
        return ! Territory::query()
            ->where('region_id', $territory->region_id)
            ->where(function ($query) use ($team): void {
                $query
                    ->whereNull('captured_by_team_id')
                    ->orWhere('captured_by_team_id', '!=', $team->id);
            })
            ->exists();
    }

    private function ensurePending(Submission|TaskerSubmission $submission): void {
        if ($submission->status !== SubmissionStatus::Pending) {
            throw new InvalidSubmissionStatus($submission);
        }
    }

    private function ensurePlayerType(Player $player, PlayerType $expected): void {
        if ($player->type !== $expected) {
            throw new InvalidPlayerType($player, $expected);
        }
    }

    private function ensureValidTaskerPassive(TaskTier $tier, bool $isPassive): void {
        if (! $tier->isCombatTier() && ! $isPassive) {
            throw new InvalidTaskerSubmissionPassive($tier);
        }
    }

    private function ensureNotHeldByTeam(?Submission $submission, Territory $territory, Team $team): void {
        if ((int) $territory->captured_by_team_id === (int) $team->id) {
            throw new TerritoryAlreadyHeld($submission, $territory, $team);
        }
    }

    private function territoryFor(Submission $submission): Territory {
        $submission->loadMissing('task.activity.territory');

        return $submission->task->activity->territory;
    }

    private function shouldCapture(
        AttackSimulation $attack,
        int $currentDefence,
        ?TaskStrategy $strategy,
    ): bool {
        if ($attack->actualTotal >= $currentDefence) {
            return true;
        }

        return $this->failChip($attack, $strategy) >= $currentDefence;
    }

    private function failChip(AttackSimulation $attack, ?TaskStrategy $strategy): int {
        return match ($strategy) {
            TaskStrategy::MachineGun => max(0, $attack->main->actual),
            default => max(1, $attack->minimumTotal),
        };
    }
}

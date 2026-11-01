<?php

namespace App\SlashCommands;

use App\Enums\Discord\KnownRole;
use App\Enums\PlayerType;
use App\Enums\SubmissionStatus;
use App\Enums\TaskTier;
use App\Game\Exceptions\InsufficientTroops;
use App\Game\Exceptions\InvalidPlayerType;
use App\Game\Exceptions\InvalidSubmissionStatus;
use App\Game\Exceptions\InvalidTaskerSubmissionPassive;
use App\Game\Exceptions\TerritoryAlreadyHeld;
use App\Game\GameCoordinator;
use App\Laracord\Commands\SlashCommand;
use App\Models\Admin;
use App\Models\Player;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskerSubmission;
use App\Models\Team;
use App\Models\Territory;
use Discord\Builders\Components\Option;
use Discord\Builders\MessageBuilder;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Attachment;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Interaction;
use Discord\Parts\User\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Str;
use React\Promise\PromiseInterface;
use Throwable;

class SubmitDropCommand extends SlashCommand {
    private const int MAX_SELECT_OPTIONS = 25;

    protected $name = 'submit';

    protected $description = 'Submit a task completion for a territory or tasker submissions channel.';

    protected GameCoordinator $coordinator;

    public function interactions(): array {
        return [
            'approve:{submissionId}' => fn (Interaction $interaction, string $submissionId) => $this->review(
                $interaction,
                $submissionId,
                SubmissionStatus::Approved,
            ),
            'deny:{submissionId}' => fn (Interaction $interaction, string $submissionId) => $this->review(
                $interaction,
                $submissionId,
                SubmissionStatus::Rejected,
            ),
            'tasker-approve:{submissionId}' => fn (Interaction $interaction, string $submissionId) => $this->reviewTasker(
                $interaction,
                $submissionId,
                SubmissionStatus::Approved,
            ),
            'tasker-deny:{submissionId}' => fn (Interaction $interaction, string $submissionId) => $this->reviewTasker(
                $interaction,
                $submissionId,
                SubmissionStatus::Rejected,
            ),
        ];
    }

    public function handle(Interaction $interaction): void {
        $territory = $this->territoryForChannel($interaction->channel_id);
        if ($territory !== null) {
            $this->handleTerritorySubmit($interaction, $territory);

            return;
        }

        $team = $this->teamForTaskerSubmissionsChannel($interaction->channel_id);
        if ($team !== null) {
            $this->handleTaskerSubmit($interaction, $team);

            return;
        }

        $this->ephemeral(
            $interaction,
            'The `/submit` command can only be used in a territory channel, or by taskers in their team\'s tasker submissions channel.',
        );
    }

    public function coordinator(): GameCoordinator {
        if (isset($this->coordinator)) {
            return $this->coordinator;
        }

        return $this->coordinator = app(GameCoordinator::class);
    }

    private function handleTerritorySubmit(Interaction $interaction, Territory $territory): void {
        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            $this->ephemeral($interaction, 'You must be a registered player to submit a task.');

            return;
        }

        if ($player->type !== PlayerType::Contestant) {
            $this->ephemeral(
                $interaction,
                'Only contestants can submit in territory channels. Taskers should use their team\'s tasker submissions channel.',
            );

            return;
        }

        $tasks = $this->tasksForTerritory($territory);
        if ($tasks->isEmpty()) {
            $this->ephemeral($interaction, 'This territory has no tasks available to submit.');

            return;
        }

        if ($tasks->count() > self::MAX_SELECT_OPTIONS) {
            $this->ephemeral(
                $interaction,
                'This territory has too many tasks to show in a Discord dropdown (max '.self::MAX_SELECT_OPTIONS.'). Ask an admin to split them.',
            );

            return;
        }

        $taskOptions = $tasks->map(function (Task $task) {
            $label = Str::limit("{$task->activity->name}: {$task->name}");

            return Option::new($label, (string) $task->id);
        })->all();

        $this->modal('Submit', $interaction)
            ->id('submit-'.$interaction->id)
            ->stringSelect('Task', options: $taskOptions, minValues: 1, maxValues: 1, required: true)
            ->fileUpload('Screenshot', minValues: 1, maxValues: 1, required: true)
            ->paragraph('Notes', placeholder: 'Optional additional information')
            ->submit($this->handleTerritoryModalSubmit(...))
            ->show();
    }

    private function handleTaskerSubmit(Interaction $interaction, Team $team): void {
        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            $this->ephemeral($interaction, 'You must be a registered player to submit a task.');

            return;
        }

        if ($player->type !== PlayerType::Tasker) {
            $this->ephemeral(
                $interaction,
                'Only taskers can submit in the tasker submissions channel. Contestants should use a territory channel.',
            );

            return;
        }

        if ((int) $player->team_id !== (int) $team->id) {
            $this->ephemeral(
                $interaction,
                'You can only submit in your own team\'s tasker submissions channel.',
            );

            return;
        }

        $tierOptions = collect(TaskTier::cases())
            ->map(fn (TaskTier $tier) => Option::new($tier->name, $tier->value))
            ->all();

        $this->modal('Tasker Submit', $interaction)
            ->id('tasker-submit-'.$interaction->id)
            ->stringSelect('Tier', key: 'tier', options: $tierOptions, minValues: 1, maxValues: 1, required: true)
            ->text('Task Name', key: 'taskName', maxLength: 100, required: true)
            ->checkbox('Passive', key: 'passive', description: 'Required for Passive, Extra, and Pets tiers')
            ->fileUpload('Screenshot', minValues: 1, maxValues: 1, required: true)
            ->paragraph('Notes', placeholder: 'Optional additional information')
            ->submit($this->handleTaskerModalSubmit(...))
            ->show();
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleTerritoryModalSubmit(Interaction $interaction, Collection $components): void {
        $interaction->acknowledgeWithResponse(ephemeral: true)->then(
            function () use ($interaction, $components) {
                try {
                    $submission = $this->createSubmissionFromModal($interaction, $components);
                } catch (TerritoryAlreadyHeld) {
                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent(
                            'Your team already holds this territory. You cannot submit tasks against your own territory.',
                        ),
                    );
                } catch (InvalidPlayerType) {
                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent(
                            'Only contestants can submit in territory channels.',
                        ),
                    );
                } catch (Throwable $error) {
                    $this->logger()->error("Failed to create submission: {$error->getMessage()}");

                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent(
                            'Failed to create the submission. Please try again.',
                        ),
                    );
                }

                return $interaction->updateOriginalResponse(
                    MessageBuilder::new()->setContent(
                        "Submission #{$submission->id} created. A review thread will be created shortly.",
                    ),
                );
            },
        );
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleTaskerModalSubmit(Interaction $interaction, Collection $components): void {
        $interaction->acknowledgeWithResponse(ephemeral: true)->then(
            function () use ($interaction, $components) {
                try {
                    $submission = $this->createTaskerSubmissionFromModal($interaction, $components);
                } catch (InvalidTaskerSubmissionPassive) {
                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent(
                            'Passive must be checked when submitting Passive, Extra, or Pets tiers.',
                        ),
                    );
                } catch (InvalidPlayerType) {
                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent(
                            'Only taskers can submit in the tasker submissions channel.',
                        ),
                    );
                } catch (Throwable $error) {
                    $this->logger()->error("Failed to create tasker submission: {$error->getMessage()}");

                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent(
                            'Failed to create the tasker submission. Please try again.',
                        ),
                    );
                }

                return $interaction->updateOriginalResponse(
                    MessageBuilder::new()->setContent(
                        "Tasker submission #{$submission->id} created. A review thread will be created shortly.",
                    ),
                );
            },
        );
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function createSubmissionFromModal(Interaction $interaction, Collection $components): Submission {
        $territory = $this->territoryForChannel($interaction->channel_id);
        if ($territory === null) {
            throw new \RuntimeException('Not a territory channel.');
        }

        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            throw new \RuntimeException('Player is not registered.');
        }

        $taskComponent = $components->get('custom_id', 'task');
        $taskId = $taskComponent?->values[0] ?? 0;
        $task = $this->taskInTerritory($taskId, $territory);
        if ($task === null) {
            throw new \RuntimeException('Selected task is not available in this territory.');
        }

        $notes = $this->notesFromComponents($components);
        $screenshotUrl = $this->requiredScreenshotUrl($interaction);

        return $this->coordinator()->createSubmission(
            $player,
            $task,
            $screenshotUrl,
            $notes,
        );
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function createTaskerSubmissionFromModal(
        Interaction $interaction,
        Collection $components,
    ): TaskerSubmission {
        $team = $this->teamForTaskerSubmissionsChannel($interaction->channel_id);
        if ($team === null) {
            throw new \RuntimeException('Not a tasker submissions channel.');
        }

        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            throw new \RuntimeException('Player is not registered.');
        }

        if ((int) $player->team_id !== (int) $team->id) {
            throw new \RuntimeException('Player is not on this team.');
        }

        $tierComponent = $components->get('custom_id', 'tier');
        $tierValue = $tierComponent?->values[0] ?? null;
        $tier = TaskTier::tryFrom((string) $tierValue);
        if ($tier === null) {
            throw new \RuntimeException('Selected tier is invalid.');
        }

        $taskNameComponent = $components->get('custom_id', 'taskName');
        $taskName = trim((string) ($taskNameComponent?->value ?? ''));
        if ($taskName === '') {
            throw new \RuntimeException('Task name is required.');
        }

        $passiveComponent = $components->get('custom_id', 'passive');
        $isPassive = (bool) ($passiveComponent?->value ?? false);

        $notes = $this->notesFromComponents($components);
        $screenshotUrl = $this->requiredScreenshotUrl($interaction);

        return $this->coordinator()->createTaskerSubmission(
            $player,
            $tier,
            $taskName,
            $isPassive,
            $screenshotUrl,
            $notes,
        );
    }

    private function review(Interaction $interaction, string $submissionId, SubmissionStatus $status): void {
        $admin = $this->resolveReviewingAdmin($interaction);
        if ($admin === null) {
            return;
        }

        $submission = Submission::find($submissionId);
        if ($submission === null) {
            $this->ephemeral($interaction, 'This submission could not be found.');

            return;
        }

        $interaction->acknowledge()->then(
            function () use ($interaction, $submission, $admin, $status, $submissionId) {
                $coordinator = $this->coordinator();

                try {
                    if ($status === SubmissionStatus::Approved) {
                        $coordinator->approveSubmission($submission, $admin);
                    } else {
                        $coordinator->rejectSubmission($submission, $admin);
                    }
                } catch (InvalidSubmissionStatus) {
                    return $this->ephemeralFollowUp($interaction, 'This submission has already been reviewed.');
                } catch (TerritoryAlreadyHeld) {
                    return $this->ephemeralFollowUp(
                        $interaction,
                        'This territory is already held by the submitter\'s team. The submission was left pending.',
                    );
                } catch (InsufficientTroops $error) {
                    return $this->ephemeralFollowUp(
                        $interaction,
                        "This team needs {$error->required} troops for the attached modifiers but only has {$error->available}.",
                    );
                } catch (Throwable $error) {
                    $this->logger()->error("Failed to review submission #{$submissionId}: {$error->getMessage()}");

                    return $this->ephemeralFollowUp(
                        $interaction,
                        'Failed to review this submission. Please try again.',
                    );
                }
            },
            function ($error) use ($submissionId) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error("Failed to acknowledge review for submission #{$submissionId}: {$reason}");
            },
        );
    }

    private function reviewTasker(Interaction $interaction, string $submissionId, SubmissionStatus $status): void {
        $admin = $this->resolveReviewingAdmin($interaction);
        if ($admin === null) {
            return;
        }

        $submission = TaskerSubmission::find($submissionId);
        if ($submission === null) {
            $this->ephemeral($interaction, 'This tasker submission could not be found.');

            return;
        }

        $interaction->acknowledge()->then(
            function () use ($interaction, $submission, $admin, $status, $submissionId) {
                $coordinator = $this->coordinator();

                try {
                    if ($status === SubmissionStatus::Approved) {
                        $coordinator->approveTaskerSubmission($submission, $admin);
                    } else {
                        $coordinator->rejectTaskerSubmission($submission, $admin);
                    }
                } catch (InvalidSubmissionStatus) {
                    return $this->ephemeralFollowUp(
                        $interaction,
                        'This tasker submission has already been reviewed.',
                    );
                } catch (Throwable $error) {
                    $this->logger()->error(
                        "Failed to review tasker submission #{$submissionId}: {$error->getMessage()}"
                    );

                    return $this->ephemeralFollowUp(
                        $interaction,
                        'Failed to review this tasker submission. Please try again.',
                    );
                }
            },
            function ($error) use ($submissionId) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error(
                    "Failed to acknowledge review for tasker submission #{$submissionId}: {$reason}"
                );
            },
        );
    }

    private function resolveReviewingAdmin(Interaction $interaction): ?Admin {
        if (! $this->memberHasAdminRole($interaction->member)) {
            $this->ephemeral($interaction, 'Only admins can review submissions.');

            return null;
        }

        $admin = Admin::where('discord_user_id', $interaction->user->id)->first();
        if ($admin === null) {
            $this->ephemeral($interaction, 'Your admin account is not synced yet. Try again in a minute.');

            return null;
        }

        return $admin;
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function notesFromComponents(Collection $components): ?string {
        $notesComponent = $components->get('custom_id', 'notes');

        return filled($notesComponent?->value) ? trim((string) $notesComponent->value) : null;
    }

    private function requiredScreenshotUrl(Interaction $interaction): string {
        $attachment = $this->screenshotAttachment($interaction);
        if ($attachment === null || ! filled($attachment->url)) {
            throw new \RuntimeException('Screenshot is required.');
        }

        return $attachment->url;
    }

    private function ephemeralFollowUp(Interaction $interaction, string $content): PromiseInterface {
        return $interaction->sendFollowUpMessage(
            MessageBuilder::new()->setContent($content),
            ephemeral: true,
        );
    }

    private function ephemeral(Interaction $interaction, string $content): PromiseInterface {
        return $this->message()->body($content)->reply($interaction, ephemeral: true);
    }

    private function territoryForChannel(?string $channelId): ?Territory {
        if ($channelId === null) {
            return null;
        }

        return Territory::where('discord_channel_id', $channelId)->first();
    }

    private function teamForTaskerSubmissionsChannel(?string $channelId): ?Team {
        if ($channelId === null) {
            return null;
        }

        return Team::where('tasker_submissions_discord_channel_id', $channelId)->first();
    }

    private function playerForInteraction(Interaction $interaction): ?Player {
        return Player::where('discord_id', $interaction->user->id)->first();
    }

    /**
     * @return IlluminateCollection<int, Task>
     */
    private function tasksForTerritory(Territory $territory): IlluminateCollection {
        return Task::query()
            ->with('activity')
            ->whereHas('activity', fn (Builder $query) => $query->where('territory_id', $territory->id))
            ->orderBy('id')
            ->get();
    }

    private function taskInTerritory(int $taskId, Territory $territory): ?Task {
        if ($taskId < 1) {
            return null;
        }

        return Task::query()
            ->with('activity.territory')
            ->whereKey($taskId)
            ->whereHas('activity', fn (Builder $query) => $query->where('territory_id', $territory->id))
            ->first();
    }

    private function screenshotAttachment(Interaction $interaction): ?Attachment {
        $attachments = $interaction->data->resolved?->attachments;

        if ($attachments === null || $attachments->count() === 0) {
            return null;
        }

        /** @var Attachment $attachment */
        $attachment = $attachments->first();

        return $attachment;
    }

    private function memberHasAdminRole(?Member $member): bool {
        $adminRoleId = KnownRole::Admin->getId();
        if ($adminRoleId === null || $member === null) {
            return false;
        }

        return $member->roles->has($adminRoleId);
    }
}

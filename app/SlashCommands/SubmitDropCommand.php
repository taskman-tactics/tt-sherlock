<?php

namespace App\SlashCommands;

use App\Discord\Submissions\SubmissionMessage;
use App\Enums\Discord\KnownRole;
use App\Enums\SubmissionStatus;
use App\Game\Exceptions\InvalidSubmissionStatus;
use App\Game\Exceptions\TerritoryAlreadyHeld;
use App\Game\GameCoordinator;
use App\Laracord\Commands\SlashCommand;
use App\Models\Admin;
use App\Models\Player;
use App\Models\Submission;
use App\Models\Task;
use App\Models\Territory;
use Discord\Builders\Components\Option;
use Discord\Builders\MessageBuilder;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Attachment;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Channel\Thread\Thread;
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

    protected $description = 'Submit a task completion for this territory.';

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
        ];
    }

    public function handle(Interaction $interaction): void {
        $territory = $this->territoryForChannel($interaction->channel_id);
        if ($territory === null) {
            $this->ephemeral($interaction, 'The `/submit` command can only be used in a territory channel.');

            return;
        }

        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            $this->ephemeral($interaction, 'You must be a registered player to submit a task.');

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
            ->submit($this->handleModalSubmit(...))
            ->show();
    }

    public function coordinator(): GameCoordinator {
        if (isset($this->coordinator)) {
            return $this->coordinator;
        }

        return $this->coordinator = app(GameCoordinator::class);
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleModalSubmit(Interaction $interaction, Collection $components): void {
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

        $notesComponent = $components->get('custom_id', 'notes');
        $notes = filled($notesComponent?->value) ? trim((string) $notesComponent->value) : null;

        $attachment = $this->screenshotAttachment($interaction);
        if ($attachment === null || ! filled($attachment->url)) {
            throw new \RuntimeException('Screenshot is required.');
        }

        return $this->coordinator()->createSubmission(
            $player,
            $task,
            $attachment->url,
            $notes,
        );
    }

    private function review(Interaction $interaction, string $submissionId, SubmissionStatus $status): void {
        if (! $this->memberHasAdminRole($interaction->member)) {
            $this->ephemeral($interaction, 'Only admins can review submissions.');

            return;
        }

        $admin = Admin::where('discord_user_id', $interaction->user->id)->first();
        if ($admin === null) {
            $this->ephemeral($interaction, 'Your admin account is not synced yet. Try again in a minute.');

            return;
        }

        $submission = Submission::find($submissionId);
        if ($submission === null) {
            $this->ephemeral($interaction, 'This submission could not be found.');

            return;
        }

        $coordinator = $this->coordinator();

        try {
            if ($status === SubmissionStatus::Approved) {
                $result = $coordinator->approveSubmission($submission, $admin);
                $submission = $result->submission;
            } else {
                $submission = $coordinator->rejectSubmission($submission, $admin);
            }
        } catch (InvalidSubmissionStatus) {
            $this->ephemeral($interaction, 'This submission has already been reviewed.');

            return;
        } catch (TerritoryAlreadyHeld) {
            $this->ephemeral(
                $interaction,
                'This territory is already held by the submitter\'s team. The submission was left pending.',
            );

            return;
        } catch (Throwable $error) {
            $this->logger()->error("Failed to review submission #{$submissionId}: {$error->getMessage()}");
            $this->ephemeral($interaction, 'Failed to review this submission. Please try again.');

            return;
        }

        $updatedContent = SubmissionMessage::body($submission);
        $builder = MessageBuilder::new()
            ->setContent($updatedContent);

        $interaction->updateMessage($builder)->then(
            function () use ($interaction, $submission, $status) {
                $this->finalizeReviewedThread($interaction, $submission);

                $label = $status === SubmissionStatus::Approved ? 'Approved' : 'Rejected';

                return $interaction->sendFollowUpMessage(
                    MessageBuilder::new()->setContent("{$label} submission #{$submission->id}."),
                    ephemeral: true,
                );
            },
            function ($error) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error("Failed to update submission review message: {$reason}");
            },
        );
    }

    private function finalizeReviewedThread(Interaction $interaction, Submission $submission): void {
        $channel = $interaction->channel;
        $title = SubmissionMessage::threadTitle($submission);

        if (! $channel instanceof Thread) {
            $this->logger()->warning("Channel for submission #{$submission->id} was not a thread");

            return;
        }

        $channel->rename($title)->then(
            fn () => $channel->archive(),
            function ($error) use ($channel, $submission) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error("Failed to rename submission #{$submission->id} thread: {$reason}");

                return $channel->archive();
            },
        )->then(null, function ($error) use ($submission) {
            $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
            $this->logger()->error("Failed to close submission #{$submission->id} thread: {$reason}");
        });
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

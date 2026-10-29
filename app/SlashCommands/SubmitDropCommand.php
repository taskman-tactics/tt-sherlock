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
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Channel\Message\Attachment;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Channel\Thread\Thread;
use Discord\Parts\Interactions\Interaction;
use Discord\Parts\User\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use React\Promise\PromiseInterface;
use Throwable;

use function React\Promise\reject;

class SubmitDropCommand extends SlashCommand {
    private const MAX_SELECT_OPTIONS = 25;

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'submit';

    /**
     * The command description.
     *
     * @var string
     */
    protected $description = 'Submit a task completion for this territory.';

    /**
     * The permissions required to use the command.
     *
     * @var array
     */
    protected $permissions = [];

    public function options(): array {
        return [];
    }

    /**
     * The command interaction routes.
     */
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

    /**
     * Handle the slash command.
     */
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

        if ($this->teamHoldsTerritory($player, $territory)) {
            $this->ephemeral(
                $interaction,
                'Your team already holds this territory. You cannot submit tasks against your own territory.',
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
            $label = Str::limit("{$task->activity->name}: {$task->name}", 100, '');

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

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleModalSubmit(Interaction $interaction, Collection $components): void {
        $interaction->acknowledgeWithResponse(ephemeral: true)->then(
            function () use ($interaction, $components) {
                return $this->createSubmissionFromModal($interaction, $components)->then(
                    function (Submission $submission) use ($interaction) {
                        return $interaction->updateOriginalResponse(
                            MessageBuilder::new()->setContent(
                                "Submission #{$submission->id} created. See the review thread in this channel.",
                            ),
                        );
                    },
                    function ($error) use ($interaction) {
                        $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                        $this->logger()->error("Failed to create submission: {$reason}");

                        return $interaction->updateOriginalResponse(
                            MessageBuilder::new()->setContent(
                                'Failed to create the submission. Please try again.',
                            ),
                        );
                    },
                );
            },
        );
    }

    /**
     * @param  Collection<int, Component>  $components
     * @return PromiseInterface<Submission>
     */
    private function createSubmissionFromModal(Interaction $interaction, Collection $components): PromiseInterface {
        $territory = $this->territoryForChannel($interaction->channel_id);
        if ($territory === null) {
            return reject(new \RuntimeException('Not a territory channel.'));
        }

        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            return reject(new \RuntimeException('Player is not registered.'));
        }

        if ($this->teamHoldsTerritory($player, $territory)) {
            return reject(new \RuntimeException('Your team already holds this territory.'));
        }

        $taskComponent = $this->componentByCustomId($components, 'task');
        $selectedValues = $taskComponent?->values;
        $taskId = (int) (is_array($selectedValues) ? ($selectedValues[0] ?? 0) : 0);
        $task = $this->taskInTerritory($taskId, $territory);
        if ($task === null) {
            return reject(new \RuntimeException('Selected task is not available in this territory.'));
        }

        $notesComponent = $this->componentByCustomId($components, 'notes');
        $notes = filled($notesComponent?->value) ? trim((string) $notesComponent->value) : null;

        $attachment = $this->screenshotAttachment($interaction);
        if ($attachment === null) {
            return reject(new \RuntimeException('Screenshot is required.'));
        }

        $channel = $interaction->channel;
        if (! $channel instanceof Channel) {
            return reject(new \RuntimeException('Could not resolve the territory channel.'));
        }

        $submission = Submission::create([
            'status' => SubmissionStatus::Pending,
            'task_id' => $task->id,
            'submitted_by' => $player->id,
            'discord_thread_id' => null,
        ]);

        $submission->setRelation('task', $task);
        $submission->setRelation('submittedBy', $player);
        $submission->setRelation('modifiers', collect());

        return $channel->startThread([
            'name' => SubmissionMessage::threadTitle($submission),
        ])->then(
            function (Thread $thread) use ($submission, $attachment, $notes) {
                $submission->discord_thread_id = $thread->id;
                $submission->save();

                return $this->postSubmissionMessage($thread, $submission, $attachment, $notes)->then(
                    fn () => $submission,
                    function ($error) use ($submission, $thread) {
                        $this->deleteThreadQuietly($thread);
                        $submission->delete();

                        return reject($error);
                    },
                );
            },
            function ($error) use ($submission) {
                $submission->delete();

                return reject($error);
            },
        );
    }

    private function postSubmissionMessage(
        Thread $thread,
        Submission $submission,
        Attachment $attachment,
        ?string $notes,
    ): PromiseInterface {
        $message = $this->message()
            ->body(SubmissionMessage::body($submission, $notes))
            ->button('Approve', style: 'success', route: "approve:{$submission->id}")
            ->button('Deny', style: 'danger', route: "deny:{$submission->id}")
            ->file($attachment->url, $attachment->filename ?: 'screenshot.png');

        $builder = $message->build()->setAllowedMentions(
            AllowedMentions::none()
                ->addRole(KnownRole::Admin->getId())
                ->addUser($submission->submittedBy->discord_id),
        );

        return $thread->sendMessage($builder);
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

        $coordinator = app(GameCoordinator::class);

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

        $existingContent = $interaction->message?->content ?? '';
        $updatedContent = SubmissionMessage::withUpdatedStatus($existingContent, $submission);

        $builder = MessageBuilder::new()
            ->setContent($updatedContent)
            ->setComponents([])
            ->setAllowedMentions(AllowedMentions::none());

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

    private function teamHoldsTerritory(Player $player, Territory $territory): bool {
        return $territory->captured_by_team_id !== null
            && (int) $territory->captured_by_team_id === (int) $player->team_id;
    }

    private function finalizeReviewedThread(Interaction $interaction, Submission $submission): void {
        $channel = $interaction->channel;
        $title = SubmissionMessage::threadTitle($submission);

        if ($channel instanceof Thread) {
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

            return;
        }

        if ($channel === null || ! in_array($channel->type ?? null, [
            Channel::TYPE_PUBLIC_THREAD,
            Channel::TYPE_PRIVATE_THREAD,
            Channel::TYPE_ANNOUNCEMENT_THREAD,
        ], true)) {
            return;
        }

        $channel->name = $title;
        $channel->save()->then(
            function () use ($channel) {
                if (! method_exists($channel, 'archive')) {
                    $channel->archived = true;

                    return $channel->save();
                }

                return $channel->archive();
            },
            function ($error) use ($submission) {
                $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                $this->logger()->error("Failed to rename submission #{$submission->id} thread: {$reason}");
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
     * @return \Illuminate\Support\Collection<int, Task>
     */
    private function tasksForTerritory(Territory $territory) {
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

    /**
     * @param  Collection<int, Component>  $components
     */
    private function componentByCustomId(Collection $components, string $customId): ?Component {
        $component = $components->find(
            fn (Component $component): bool => $component->custom_id === $customId,
        );

        return $component instanceof Component ? $component : null;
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

    private function deleteThreadQuietly(Thread $thread): void {
        $thread->delete()->then(null, function ($error) use ($thread) {
            $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
            $this->logger()->error("Failed to delete orphan submission thread {$thread->id}: {$reason}");
        });
    }
}

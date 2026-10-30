<?php

namespace App\SlashCommands;

use App\Game\Exceptions\InvalidSubmissionStatus;
use App\Game\Exceptions\ModifierAttachmentNotFound;
use App\Laracord\Commands\SlashCommand;
use App\Models\Modifier;
use App\SlashCommands\Concerns\InteractsWithReviewThreadModifiers;
use Discord\Builders\Components\Option;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Str;
use Throwable;

class RemoveModifierCommand extends SlashCommand {
    use InteractsWithReviewThreadModifiers;

    protected $name = 'remove-modifier';

    protected $description = 'Remove a modifier from the submission in this review thread.';

    public function handle(Interaction $interaction): void {
        if (($message = $this->adminGateMessage($interaction)) !== null) {
            $this->ephemeral($interaction, $message);

            return;
        }

        if (($message = $this->reviewThreadGateMessage($interaction->channel_id)) !== null) {
            $this->ephemeral($interaction, $message);

            return;
        }

        $submission = $this->pendingReviewSubmissionFor($interaction->channel_id);
        if ($submission === null) {
            $this->ephemeral($interaction, 'This command can only be used inside a review thread.');

            return;
        }

        $attachments = $submission->modifiers()
            ->orderByPivot('id')
            ->get();

        if ($attachments->isEmpty()) {
            $this->ephemeral($interaction, 'No modifiers to remove.');

            return;
        }

        if ($attachments->count() > self::MAX_SELECT_OPTIONS) {
            $this->ephemeral(
                $interaction,
                'This submission has too many modifiers to show in a Discord dropdown (max '.self::MAX_SELECT_OPTIONS.').',
            );

            return;
        }

        $options = $attachments->map(function (Modifier $modifier) {
            $label = Str::limit($modifier->label, 100);
            $pivotId = (string) $modifier->pivot->id;

            return Option::new($label, $pivotId);
        })->all();

        $this->modal('Remove modifier', $interaction)
            ->id('remove-modifier-'.$interaction->id)
            ->stringSelect('Modifier', key: 'modifier', options: $options, minValues: 1, maxValues: 1, required: true)
            ->submit($this->handleModalSubmit(...))
            ->show();
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleModalSubmit(Interaction $interaction, Collection $components): void {
        $interaction->acknowledgeWithResponse(ephemeral: true)->then(
            function () use ($interaction, $components) {
                if (($message = $this->adminGateMessage($interaction)) !== null) {
                    return $this->updateEphemeral($interaction, $message);
                }

                if (($message = $this->reviewThreadGateMessage($interaction->channel_id)) !== null) {
                    return $this->updateEphemeral($interaction, $message);
                }

                $admin = $this->adminFor($interaction);
                $submission = $this->pendingReviewSubmissionFor($interaction->channel_id);

                if ($admin === null || $submission === null) {
                    return $this->updateEphemeral($interaction, 'Unable to update this submission.');
                }

                $modifierComponent = $components->get('custom_id', 'modifier');
                $attachmentId = (int) ($modifierComponent?->values[0] ?? 0);

                if ($attachmentId < 1) {
                    return $this->updateEphemeral(
                        $interaction,
                        'That modifier attachment could not be found.',
                    );
                }

                $attached = $submission->modifiers()
                    ->wherePivot('id', $attachmentId)
                    ->first();

                if ($attached === null) {
                    return $this->updateEphemeral(
                        $interaction,
                        'That modifier attachment could not be found.',
                    );
                }

                $label = $attached->label;

                try {
                    $this->coordinator()->removeSubmissionModifier(
                        $submission,
                        $attachmentId,
                        $admin,
                    );
                } catch (InvalidSubmissionStatus) {
                    return $this->updateEphemeral(
                        $interaction,
                        'Modifiers can only be changed on pending submissions.',
                    );
                } catch (ModifierAttachmentNotFound) {
                    return $this->updateEphemeral(
                        $interaction,
                        'That modifier attachment could not be found.',
                    );
                } catch (Throwable $error) {
                    $this->logger()->error(
                        "Failed to remove modifier attachment #{$attachmentId} from submission #{$submission->id}: {$error->getMessage()}",
                    );

                    return $this->updateEphemeral(
                        $interaction,
                        'Failed to remove the modifier. Please try again.',
                    );
                }

                return $this->updateEphemeral($interaction, "Removed {$label}.");
            },
        );
    }
}

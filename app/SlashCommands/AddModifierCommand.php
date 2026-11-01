<?php

namespace App\SlashCommands;

use App\Game\Exceptions\InvalidSubmissionStatus;
use App\Laracord\Commands\SlashCommand;
use App\Models\Modifier;
use App\SlashCommands\Concerns\InteractsWithReviewThreadModifiers;
use Discord\Builders\Components\Option;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Str;
use Throwable;

class AddModifierCommand extends SlashCommand {
    use InteractsWithReviewThreadModifiers;

    protected $name = 'add-modifier';

    protected $description = 'Attach a modifier to the submission in this review thread.';

    public function handle(Interaction $interaction): void {
        if (($message = $this->adminGateMessage($interaction)) !== null) {
            $this->ephemeral($interaction, $message);

            return;
        }

        if (($message = $this->reviewThreadGateMessage($interaction->channel_id)) !== null) {
            $this->ephemeral($interaction, $message);

            return;
        }

        $modifiers = Modifier::query()->orderBy('label')->orderBy('id')->get();
        if ($modifiers->isEmpty()) {
            $this->ephemeral($interaction, 'No modifiers available.');

            return;
        }

        if ($modifiers->count() > self::MAX_SELECT_OPTIONS) {
            $this->ephemeral(
                $interaction,
                'There are too many modifiers to show in a Discord dropdown (max '.self::MAX_SELECT_OPTIONS.').',
            );

            return;
        }

        $options = $modifiers->map(function (Modifier $modifier) {
            $impactsMinimum = $modifier->impacts_minimum ? '*' : '';
            $label = "{$modifier->label}{$impactsMinimum} ({$modifier->additional_roll})";

            if ((int) $modifier->troops_cost > 0) {
                $label .= " - {$modifier->troops_cost} troops";
            }

            return Option::new(Str::limit($label, 100), (string) $modifier->id);
        })->all();

        $this->modal('Add modifier', $interaction)
            ->id('add-modifier-'.$interaction->id)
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
                $modifierId = (int) ($modifierComponent?->values[0] ?? 0);
                $modifier = Modifier::query()->find($modifierId);

                if ($modifier === null) {
                    return $this->updateEphemeral($interaction, 'That modifier could not be found.');
                }

                try {
                    $this->coordinator()->addSubmissionModifier($submission, $modifier, $admin);
                } catch (InvalidSubmissionStatus) {
                    return $this->updateEphemeral(
                        $interaction,
                        'Modifiers can only be changed on pending submissions.',
                    );
                } catch (Throwable $error) {
                    $this->logger()->error(
                        "Failed to add modifier #{$modifier->id} to submission #{$submission->id}: {$error->getMessage()}",
                    );

                    return $this->updateEphemeral(
                        $interaction,
                        'Failed to add the modifier. Please try again.',
                    );
                }

                return $this->updateEphemeral($interaction, "Added {$modifier->label}.");
            },
        );
    }
}

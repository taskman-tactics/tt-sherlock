<?php

namespace App\SlashCommands\Concerns;

use App\Models\Admin;
use App\Models\Team;
use Discord\Builders\Components\Option;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Str;
use Throwable;

trait AwardsTeamBalance {
    use InteractsWithAdminGate;

    private const int MAX_SELECT_OPTIONS = 25;

    abstract protected function awardNoun(): string;

    abstract protected function modalTitle(): string;

    abstract protected function deniedMessage(): string;

    abstract protected function performAward(Team $team, int $amount, Admin $by, ?string $notes): int;

    abstract protected function underflowMessage(Team $team, int $available): string;

    abstract protected function isUnderflow(Throwable $error): bool;

    public function handle(Interaction $interaction): void {
        if (($message = $this->adminGateMessage($interaction, $this->deniedMessage())) !== null) {
            $this->ephemeral($interaction, $message);

            return;
        }

        $teams = Team::query()->orderBy('name')->orderBy('id')->get();
        if ($teams->isEmpty()) {
            $this->ephemeral($interaction, 'No teams are available.');

            return;
        }

        if ($teams->count() > self::MAX_SELECT_OPTIONS) {
            $this->ephemeral(
                $interaction,
                'There are too many teams to show in a Discord dropdown (max '.self::MAX_SELECT_OPTIONS.').',
            );

            return;
        }

        $options = $teams->map(function (Team $team) {
            $label = Str::limit((string) $team->name, 100);

            return Option::new($label, (string) $team->id);
        })->all();

        $noun = $this->awardNoun();

        $this->modal($this->modalTitle(), $interaction)
            ->id($this->getName().'-'.$interaction->id)
            ->stringSelect('Team', key: 'team', options: $options, minValues: 1, maxValues: 1, required: true)
            ->text(
                'Amount',
                key: 'amount',
                maxLength: 11,
                placeholder: "Signed integer (e.g. 10 or -5 {$noun})",
                required: true,
            )
            ->paragraph('Notes', key: 'notes', placeholder: 'Optional notes for the award')
            ->submit($this->handleModalSubmit(...))
            ->show();
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleModalSubmit(Interaction $interaction, Collection $components): void {
        $interaction->acknowledgeWithResponse(ephemeral: true)->then(
            function () use ($interaction, $components) {
                if (($message = $this->adminGateMessage($interaction, $this->deniedMessage())) !== null) {
                    return $this->updateEphemeral($interaction, $message);
                }

                $admin = $this->adminFor($interaction);
                if ($admin === null) {
                    return $this->updateEphemeral($interaction, 'Unable to resolve your admin account.');
                }

                $teamComponent = $components->get('custom_id', 'team');
                $teamId = (int) ($teamComponent?->values[0] ?? 0);
                $team = Team::query()->find($teamId);

                if ($team === null) {
                    return $this->updateEphemeral($interaction, 'That team could not be found.');
                }

                $amountComponent = $components->get('custom_id', 'amount');
                $amountRaw = trim((string) ($amountComponent?->value ?? ''));
                $amount = filter_var($amountRaw, FILTER_VALIDATE_INT);

                if ($amount === false) {
                    return $this->updateEphemeral(
                        $interaction,
                        'Amount must be a whole number (for example 10 or -5).',
                    );
                }

                if ($amount === 0) {
                    return $this->updateEphemeral($interaction, 'Amount must be non-zero.');
                }

                $notesComponent = $components->get('custom_id', 'notes');
                $notes = filled($notesComponent?->value) ? trim((string) $notesComponent->value) : null;

                try {
                    $applied = $this->performAward($team, $amount, $admin, $notes);
                } catch (Throwable $error) {
                    if ($this->isUnderflow($error)) {
                        $team->refresh();

                        return $this->updateEphemeral(
                            $interaction,
                            $this->underflowMessage($team, $this->availableBalance($team)),
                        );
                    }

                    $this->logger()->error(
                        "Failed manual {$this->awardNoun()} award for team #{$team->id}: {$error->getMessage()}",
                    );

                    return $this->updateEphemeral(
                        $interaction,
                        'Failed to apply the award. Please try again.',
                    );
                }

                $team->refresh();
                $noun = $this->awardNoun();
                $message = "Awarded {$applied} {$noun} to {$team->name} (now {$this->availableBalance($team)}).";

                if ($notes !== null) {
                    $message .= " Notes: {$notes}";
                }

                return $this->updateEphemeral($interaction, $message);
            },
        );
    }

    abstract protected function availableBalance(Team $team): int;
}

<?php

namespace App\SlashCommands;

use App\Discord\Combat\AttackStatisticsMessage;
use App\Game\Combat\AttackSimulator;
use App\Laracord\Commands\SlashCommand;
use App\Models\Modifier;
use App\Models\Task;
use App\Models\Territory;
use Discord\Builders\Components\Option;
use Discord\Builders\MessageBuilder;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Str;
use React\Promise\PromiseInterface;
use Throwable;

class SimulateCommand extends SlashCommand {
    private const int MAX_SELECT_OPTIONS = 25;

    protected $name = 'simulate';

    protected $description = 'Simulate attacks on this territory and see expected results.';

    public function getDescription(): string {
        $samples = (int) config('taskman-tactics.attack_statistics_samples');

        return "Simulate {$samples} attacks on this territory and see expected results.";
    }

    public function handle(Interaction $interaction): void {
        $territory = $this->territoryForChannel($interaction->channel_id);
        if ($territory === null) {
            $this->ephemeral(
                $interaction,
                'The `/simulate` command can only be used in a territory channel.',
            );

            return;
        }

        $tasks = $this->tasksForTerritory($territory);
        if ($tasks->isEmpty()) {
            $this->ephemeral($interaction, 'This territory has no tasks available to simulate.');

            return;
        }

        if ($tasks->count() > self::MAX_SELECT_OPTIONS) {
            $this->ephemeral(
                $interaction,
                'This territory has too many tasks to show in a Discord dropdown (max '.self::MAX_SELECT_OPTIONS.').',
            );

            return;
        }

        $modifiers = Modifier::query()->orderBy('label')->orderBy('id')->get();
        if ($modifiers->count() > self::MAX_SELECT_OPTIONS) {
            $this->ephemeral(
                $interaction,
                'There are too many modifiers to show in a Discord dropdown (max '.self::MAX_SELECT_OPTIONS.').',
            );

            return;
        }

        $taskOptions = $tasks->map(function (Task $task) {
            $label = Str::limit("{$task->activity->name}: {$task->name}");

            return Option::new($label, (string) $task->id);
        })->all();

        $modal = $this->modal('Simulate attack', $interaction)
            ->id('simulate-'.$interaction->id)
            ->stringSelect('Task', key: 'task', options: $taskOptions, minValues: 1, maxValues: 1, required: true);

        if ($modifiers->isNotEmpty()) {
            $modifierOptions = $modifiers->map(function (Modifier $modifier) {
                $impactsMinimum = $modifier->impacts_minimum ? '*' : '';
                $label = "{$modifier->label}{$impactsMinimum} ({$modifier->additional_roll})";

                if ((int) $modifier->troops_cost > 0) {
                    $label .= " - {$modifier->troops_cost} troops";
                }

                return Option::new(Str::limit($label, 100), (string) $modifier->id);
            })->all();

            $modal->stringSelect(
                'Modifiers',
                key: 'modifiers',
                options: $modifierOptions,
                minValues: 0,
                maxValues: $modifiers->count(),
            );
        }

        $modal->submit($this->handleModalSubmit(...))->show();
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleModalSubmit(Interaction $interaction, Collection $components): void {
        $interaction->acknowledgeWithResponse(ephemeral: true)->then(
            function () use ($interaction, $components) {
                try {
                    return $this->respondWithStatistics($interaction, $components);
                } catch (Throwable $error) {
                    $this->logger()->error("Failed to simulate attack: {$error->getMessage()}");

                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent(
                            'Failed to simulate the attack. Please try again.',
                        ),
                    );
                }
            },
        );
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function respondWithStatistics(Interaction $interaction, Collection $components): PromiseInterface {
        $territory = $this->territoryForChannel($interaction->channel_id);
        if ($territory === null) {
            return $interaction->updateOriginalResponse(
                MessageBuilder::new()->setContent(
                    'The `/simulate` command can only be used in a territory channel.',
                ),
            );
        }

        $taskComponent = $components->get('custom_id', 'task');
        $taskId = (int) ($taskComponent?->values[0] ?? 0);
        $task = $this->taskInTerritory($taskId, $territory);

        if ($task === null) {
            return $interaction->updateOriginalResponse(
                MessageBuilder::new()->setContent(
                    'That task could not be found in this territory.',
                ),
            );
        }

        $modifiers = $this->modifiersFromModal($components);
        $stats = app(AttackSimulator::class)->forecast(
            $task,
            $modifiers,
            (int) $territory->current_hitpoints,
        );

        $builder = AttackStatisticsMessage::apply(
            $this->message(),
            $stats,
            $territory->name,
            $task->name,
        )->build();

        return $interaction->updateOriginalResponse($builder);
    }

    /**
     * @param  Collection<int, Component>  $components
     * @return IlluminateCollection<int, Modifier>
     */
    private function modifiersFromModal(Collection $components): IlluminateCollection {
        $modifierComponent = $components->get('custom_id', 'modifiers');
        $values = $modifierComponent?->values;

        if ($values === null) {
            return collect();
        }

        $ids = collect($values)
            ->map(fn ($value) => (int) $value)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Modifier::query()
            ->whereIn('id', $ids->all())
            ->orderBy('label')
            ->orderBy('id')
            ->get();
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
            ->with('activity')
            ->whereKey($taskId)
            ->whereHas('activity', fn (Builder $query) => $query->where('territory_id', $territory->id))
            ->first();
    }
}

<?php

namespace App\SlashCommands;

use App\Discord\Reinforcements\ReinforcementMessage;
use App\Enums\PlayerRank;
use App\Game\Exceptions\InsufficientTroops;
use App\Game\Exceptions\TerritoryNotHeld;
use App\Game\GameCoordinator;
use App\Laracord\Commands\SlashCommand;
use App\Models\Player;
use App\Models\Team;
use App\Models\Territory;
use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Carbon;
use React\Promise\PromiseInterface;
use Throwable;

class ReinforceCommand extends SlashCommand {
    protected $name = 'reinforce';

    protected $description = 'Dispatch reinforcements to defend a territory your team holds.';

    protected GameCoordinator $coordinator;

    public function options(): array {
        return [
            [
                'name' => 'size',
                'description' => 'Defence points to add (costs 10 troops each)',
                'type' => Option::INTEGER,
                'required' => true,
                'min_value' => 1,
            ],
        ];
    }

    public function interactions(): array {
        return [
            'confirm:{territoryId}:{size}:{playerId}' => fn (
                Interaction $interaction,
                string $territoryId,
                string $size,
                string $playerId,
            ) => $this->confirm(
                $interaction,
                (int) $territoryId,
                (int) $size,
                (int) $playerId,
            ),
        ];
    }

    public function handle(Interaction $interaction): void {
        $territory = $this->territoryForChannel($interaction->channel_id);
        if ($territory === null) {
            $this->ephemeral(
                $interaction,
                'The `/reinforce` command can only be used in a territory channel your team currently holds.',
            );

            return;
        }

        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            $this->ephemeral($interaction, 'You must be a registered player to reinforce a territory.');

            return;
        }

        if (($message = $this->authorityGateMessage($player, $territory)) !== null) {
            $this->ephemeral($interaction, $message);

            return;
        }

        $size = (int) $this->value('size');
        if ($size < 1) {
            $this->ephemeral($interaction, 'Reinforcement size must be at least 1.');

            return;
        }

        $player->loadMissing('team');
        /** @var Team $team */
        $team = $player->team;
        $cost = GameCoordinator::reinforcementTroopCost($size);
        $available = (int) $team->troops;

        if ($available < $cost) {
            $this->ephemeral(
                $interaction,
                "Your team does not have enough troops. Reinforcing with size {$size} costs {$cost} troops, but you only have {$available}.",
            );

            return;
        }

        $remaining = $available - $cost;
        $arrivesAt = $this->coordinator()->reinforcementArrivesAt($territory, $team);
        $body = $this->previewBody($territory, $size, $cost, $remaining, $arrivesAt);

        $this->message()
            ->body($body)
            ->button(
                'Confirm',
                style: 'success',
                route: "confirm:{$territory->id}:{$size}:{$player->id}",
            )
            ->reply($interaction, ephemeral: true);
    }

    private function confirm(
        Interaction $interaction,
        int $territoryId,
        int $size,
        int $playerId,
    ): PromiseInterface {
        $player = $this->playerForInteraction($interaction);

        if ($player === null || (int) $player->id !== $playerId) {
            return $this->ephemeral($interaction, 'Only the player who started this reinforcement can confirm it.');
        }

        $territory = Territory::query()->find($territoryId);
        if ($territory === null) {
            return $this->ephemeral($interaction, 'That territory could not be found.');
        }

        if (($message = $this->authorityGateMessage($player, $territory)) !== null) {
            return $this->ephemeral($interaction, $message);
        }

        if ($size < 1) {
            return $this->ephemeral($interaction, 'Reinforcement size must be at least 1.');
        }

        $player->loadMissing('team');
        $team = $player->team;
        if ($team === null) {
            return $this->ephemeral($interaction, 'You must belong to a team to reinforce a territory.');
        }

        $cost = GameCoordinator::reinforcementTroopCost($size);
        $available = (int) $team->troops;

        if ($available < $cost) {
            return $this->ephemeral(
                $interaction,
                "Your team does not have enough troops. Reinforcing with size {$size} costs {$cost} troops, but you only have {$available}.",
            );
        }

        try {
            $reinforcement = $this->coordinator()->dispatchReinforcement($player, $territory, $size);
        } catch (InsufficientTroops $error) {
            return $this->ephemeral(
                $interaction,
                "Your team does not have enough troops. Reinforcing with size {$size} costs {$error->required} troops, but you only have {$error->available}.",
            );
        } catch (TerritoryNotHeld) {
            return $this->ephemeral(
                $interaction,
                'Your team must currently hold this territory to reinforce it.',
            );
        } catch (Throwable $error) {
            $this->logger()->error(
                "Failed to dispatch reinforcement for player #{$player->id} on territory #{$territory->id}: {$error->getMessage()}",
            );

            return $this->ephemeral($interaction, 'Failed to dispatch reinforcements. Please try again.');
        }

        $arrival = ReinforcementMessage::arrivalPhrase($reinforcement->arrives_at);

        return $this->ephemeral(
            $interaction,
            "Reinforcements dispatched to {$territory->name}. Size {$reinforcement->size} ({$reinforcement->troops} troops). Arrives {$arrival}.",
        );
    }

    private function previewBody(
        Territory $territory,
        int $size,
        int $cost,
        int $remaining,
        Carbon $arrivesAt,
    ): string {
        $arrival = ReinforcementMessage::arrivalPhrase($arrivesAt);
        $projected = (int) $territory->current_hitpoints + $size;
        $max = (int) $territory->max_hitpoints;

        $lines = [
            "Dispatch **{$size}** reinforcements to **{$territory->name}**.",
            "Cost: **{$cost}** troops. Your team will have **{$remaining}** troops left.",
            "Troops arrive {$arrival}.",
        ];

        if ($projected > $max) {
            $lines[] = "Note: current defence is {$territory->current_hitpoints}; size {$size} would exceed max defence ({$max}) and will be clamped on arrival.";
        }

        return implode("\n", $lines);
    }

    private function authorityGateMessage(Player $player, Territory $territory): ?string {
        $player->loadMissing('team');

        if ($player->team === null) {
            return 'You must belong to a team to reinforce a territory.';
        }

        if (! in_array($player->rank, [PlayerRank::Captain, PlayerRank::Lieutenant], true)) {
            return 'Only Captains and Lieutenants can dispatch reinforcements.';
        }

        if ((int) $territory->captured_by_team_id !== (int) $player->team_id) {
            return 'Your team must currently hold this territory to reinforce it.';
        }

        return null;
    }

    public function coordinator(): GameCoordinator {
        if (isset($this->coordinator)) {
            return $this->coordinator;
        }

        return $this->coordinator = app(GameCoordinator::class);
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
}

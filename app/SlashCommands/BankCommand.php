<?php

namespace App\SlashCommands;

use App\Enums\Discord\KnownServer;
use App\Enums\PlayerType;
use App\Laracord\Commands\SlashCommand;
use App\Models\BankScreenshot;
use App\Models\BankScreenshotType;
use App\Models\Player;
use App\Models\Team;
use Discord\Builders\MessageBuilder;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\AllowedMentions;
use Discord\Parts\Channel\Message\Attachment;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Channel\Message\Message;
use Discord\Parts\Channel\Thread\Thread;
use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Str;
use React\Promise\PromiseInterface;
use Throwable;

use function React\Promise\reject;

class BankCommand extends SlashCommand {
    private const int MAX_AUTOCOMPLETE_CHOICES = 25;

    protected $name = 'bank';

    protected $description = 'Submit a bank screenshot for your team.';

    public function options(): array {
        return [
            [
                'name' => 'type',
                'description' => 'The bank screenshot type to submit',
                'type' => Option::STRING,
                'required' => true,
                'autocomplete' => true,
            ],
        ];
    }

    public function autocomplete(): array {
        return [
            'type' => function (Interaction $interaction, mixed $value): array {
                $query = BankScreenshotType::query()->orderBy('name');

                $search = trim((string) $value);
                if ($search !== '') {
                    $query->where('name', 'like', '%'.$search.'%');
                }

                return $query
                    ->limit(self::MAX_AUTOCOMPLETE_CHOICES)
                    ->get()
                    ->mapWithKeys(fn (BankScreenshotType $type): array => [
                        Str::limit($type->name, 100, '') => (string) $type->id,
                    ])
                    ->all();
            },
        ];
    }

    public function handle(Interaction $interaction): void {
        $team = $this->teamForBankScreenshotsChannel($interaction->channel_id);
        if ($team === null) {
            $this->ephemeral(
                $interaction,
                'The `/bank` command can only be used in your team\'s bank screenshots channel.',
            );

            return;
        }

        $player = $this->playerForInteraction($interaction);
        if ($player === null) {
            $this->ephemeral($interaction, 'You must be a registered player to submit a bank screenshot.');

            return;
        }

        if ($player->type !== PlayerType::Contestant) {
            $this->ephemeral($interaction, 'Only contestants can submit bank screenshots.');

            return;
        }

        if ((int) $player->team_id !== (int) $team->id) {
            $this->ephemeral(
                $interaction,
                'You can only submit bank screenshots in your own team\'s bank screenshots channel.',
            );

            return;
        }

        $type = $this->typeFromOption();
        if ($type === null) {
            $this->ephemeral($interaction, 'Select a valid bank screenshot type.');

            return;
        }

        $this->modal('Bank Screenshot', $interaction)
            ->id('bank-'.$interaction->id)
            ->textDisplay('**Type:** '.Str::limit($type->name, 100, ''))
            ->textDisplay('**Instructions**'."\n".Str::limit($type->instructions, 3900, ''))
            ->fileUpload('Screenshot', minValues: 1, maxValues: 1, required: true)
            ->submit(fn (Interaction $modalInteraction, Collection $components) => $this->handleModalSubmit(
                $modalInteraction,
                $components,
                $type,
                $player,
                $team,
            ))
            ->show();
    }

    /**
     * @param  Collection<int, Component>  $components
     */
    private function handleModalSubmit(
        Interaction $interaction,
        Collection $components,
        BankScreenshotType $type,
        Player $player,
        Team $team,
    ): void {
        $interaction->acknowledgeWithResponse(ephemeral: true)->then(
            function () use ($interaction, $type, $player, $team) {
                try {
                    $screenshotUrl = $this->requiredScreenshotUrl($interaction);
                } catch (Throwable $error) {
                    return $interaction->updateOriginalResponse(
                        MessageBuilder::new()->setContent($error->getMessage()),
                    );
                }

                $screenshot = BankScreenshot::query()->create([
                    'type_id' => $type->id,
                    'player_id' => $player->id,
                    'screenshot_url' => $screenshotUrl,
                    'discord_message_id' => null,
                ]);

                return $this->postBankScreenshot($screenshot, $type, $player->fresh(), $team)->then(
                    function () use ($interaction, $screenshot) {
                        return $interaction->updateOriginalResponse(
                            MessageBuilder::new()->setContent(
                                "Bank screenshot #{$screenshot->id} submitted.",
                            ),
                        );
                    },
                    function ($error) use ($interaction, $screenshot) {
                        $reason = $error instanceof Throwable ? $error->getMessage() : (string) $error;
                        $this->logger()->error(
                            "Failed to post bank screenshot #{$screenshot->id} to Discord: {$reason}"
                        );

                        return $interaction->updateOriginalResponse(
                            MessageBuilder::new()->setContent(
                                "Bank screenshot #{$screenshot->id} was saved, but posting to Discord failed. Ask an admin for help.",
                            ),
                        );
                    },
                );
            },
        );
    }

    private function postBankScreenshot(
        BankScreenshot $screenshot,
        BankScreenshotType $type,
        Player $player,
        Team $team,
    ): PromiseInterface {
        $guild = KnownServer::default()->getObject();
        $channel = $guild?->channels->get('id', $team->bank_screenshots_discord_channel_id);

        if (! $channel instanceof Channel) {
            return reject(new \RuntimeException(
                "Could not resolve bank screenshots channel {$team->bank_screenshots_discord_channel_id}."
            ));
        }

        return $this->ensurePlayerBankThread($channel, $player)->then(
            function (Thread $thread) use ($screenshot, $type, $player) {
                return $this->sendBankScreenshotMessage($thread, $screenshot, $type, $player);
            },
        );
    }

    private function ensurePlayerBankThread(Channel $channel, Player $player): PromiseInterface {
        if ($player->bank_screenshots_discord_thread_id !== null) {
            return $channel->threads->fetch($player->bank_screenshots_discord_thread_id)->then(
                fn (Thread $thread) => $thread,
                function () use ($channel, $player) {
                    $this->logger()->warning(
                        "Player {$player->id} bank screenshots thread {$player->bank_screenshots_discord_thread_id} missing; recreating"
                    );
                    $player->bank_screenshots_discord_thread_id = null;
                    $player->save();

                    return $this->createPlayerBankThread($channel, $player);
                },
            );
        }

        return $this->createPlayerBankThread($channel, $player);
    }

    private function createPlayerBankThread(Channel $channel, Player $player): PromiseInterface {
        return $channel->startThread([
            'name' => Str::limit("{$player->name}'s Bank Screenshots", 100, ''),
        ])->then(function (Thread $thread) use ($player): Thread {
            $player->bank_screenshots_discord_thread_id = $thread->id;
            $player->save();

            return $thread;
        });
    }

    private function sendBankScreenshotMessage(
        Thread $thread,
        BankScreenshot $screenshot,
        BankScreenshotType $type,
        Player $player,
    ): PromiseInterface {
        $body = "**Type:** {$type->name}\n<@{$player->discord_id}>";

        $builder = $this->message()
            ->body($body)
            ->file($screenshot->screenshot_url, 'screenshot.png')
            ->build()
            ->setAllowedMentions(
                AllowedMentions::none()->addUser($player->discord_id),
            );

        return $thread->sendMessage($builder)->then(function (Message $message) use ($screenshot): Message {
            $screenshot->discord_message_id = $message->id;
            $screenshot->save();

            return $message;
        });
    }

    private function typeFromOption(): ?BankScreenshotType {
        $typeId = (int) $this->value('type');
        if ($typeId < 1) {
            return null;
        }

        return BankScreenshotType::query()->find($typeId);
    }

    private function teamForBankScreenshotsChannel(?string $channelId): ?Team {
        if ($channelId === null) {
            return null;
        }

        return Team::where('bank_screenshots_discord_channel_id', $channelId)->first();
    }

    private function playerForInteraction(Interaction $interaction): ?Player {
        return Player::where('discord_id', $interaction->user->id)->first();
    }

    private function requiredScreenshotUrl(Interaction $interaction): string {
        $attachment = $this->screenshotAttachment($interaction);
        if ($attachment === null || ! filled($attachment->url)) {
            throw new \RuntimeException('Screenshot is required.');
        }

        return $attachment->url;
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

    private function ephemeral(Interaction $interaction, string $content): PromiseInterface {
        return $this->message()->body($content)->reply($interaction, ephemeral: true);
    }
}

<?php

namespace App\SlashCommands;

use App\Laracord\Commands\SlashCommand;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use GuzzleHttp\Client;

class TaskCommand extends SlashCommand
{
    public const TIER_EMOJIS = [
        'Easy' => '<:opal:1558176809965592576>',
        'Medium' => '<:emerald:1558176805439934596>',
        'Hard' => '<:dragonstone:1558176804005486783>',
        'Elite' => '<:zenyte:1558176816559030464>',
    ];

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'task';

    protected $description = 'Fetches the current task for a given RSN';

    public function options(): array
    {
        return [
            [
                'name' => 'rsn',
                'description' => 'The RSN to fetch current task for',
                'type' => Option::STRING,
                'required' => true,
            ]
        ];
    }

    /**
     * Handle the slash command.
     *
     * @param  Interaction  $interaction
     */
    public function handle($interaction): void
    {
        $rsn = $this->value('rsn');

        $client = new Client([
            'base_uri' => 'https://taskman.up.railway.app',
        ]);

        $res = $client->get("/task/command/$rsn");
        $json = json_decode($res->getBody()->getContents());

        $taskName = $json->task->name;
        $taskImage = $json->task->imageUrl;
        $tier = $json->tier;
        $tierEmoji = self::TIER_EMOJIS[$tier];
        $progress = $json->progressPercentage;

        $interaction->respondWithMessage(
            $this->message()
                ->title($rsn)
                ->content(<<<EOT
                **Task:** ${taskName}
                **Tier:** ${tierEmoji} ${tier} (${progress}%)
                EOT)
                ->thumbnailUrl($taskImage)
                ->build(),
        );
    }

    /**
     * @param  Interaction  $interaction
     * @param  Collection<Component>  $components
     *
     * @return void
     */
    private function submitDrop(Interaction $interaction, Collection $components): void {
        dump($components);
        $interaction->respondWithMessage(
            $this->message()
              ->title('Example')
              ->content('Hello world!')
              ->build(),
        );
    }

    /**
     * The command interaction routes.
     */
    public function interactions(): array
    {
        return [
            'wave' => fn (Interaction $interaction) => $this->message('👋')->reply($interaction),
        ];
    }
}

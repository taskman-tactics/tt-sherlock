<?php

namespace App\SlashCommands;

use App\Models\Region;
use App\Models\Territory;
use Discord\Builders\Components\ChannelSelect;
use Discord\Builders\Components\FileUpload;
use Discord\Builders\Components\Label;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Command\Option;
use Discord\Parts\Interactions\Interaction;
use App\Laracord\Commands\SlashCommand;

class SubmitDropCommand extends SlashCommand
{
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
    protected $description = 'The Submit Drop Command slash command.';

    /**
     * The permissions required to use the command.
     *
     * @var array
     */
    protected $permissions = [];

    public function options(): array
    {
        $regionChoices = Region::all()->map(static fn(Region $region) => [
            'name' => $region->name,
            'value' => $region->id
        ]);

        return [
            // [
            //     'name' => 'region',
            //     'description' => 'The name of the region.',
            //     'type' => Option::INTEGER,
            //     'required' => true,
            //     'choices' => $regionChoices->toArray(),
            // ],
            [
                'name' => 'territory',
                'description' => 'The name of the region.',
                'type' => Option::STRING,
                'required' => true,
            ]
        ];
    }

    public function autocomplete(): array
    {
        return [
            'territory' => function ($int, $value, ...$rest) {
                dump($int);
                dump($value);
                dump($rest);

                return ['Batata', 'Banana'];
            }
        ];
    }

    /**
     * Handle the slash command.
     *
     * @param  Interaction  $interaction
     */
    public function handle($interaction): void
    {
        $regionId = $this->value('region');

        $territoryOptions = Territory::where('region_id', $regionId)
            ->get()
            ->map(fn(Territory $territory) => [
                'label' => $territory->name,
                'value' => $territory->name
            ]);

        $this->modal('Submit Drop', $interaction)
            ->stringSelect('Territory', options: $territoryOptions->toArray())
            ->fileUpload('Screenshot')
            ->submit($this->submitDrop(...))
            ->show();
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
              ->build()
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

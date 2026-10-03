<?php

namespace App\SlashCommands;

use Discord\Builders\Components\FileUpload;
use Discord\Builders\Components\Label;
use Discord\Builders\Components\TextInput;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Str;
use Laracord\Commands\SlashCommand;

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
     * The command options.
     *
     * @var array
     */
    protected $options = [];

    /**
     * The permissions required to use the command.
     *
     * @var array
     */
    protected $permissions = [];

    /**
     * Indicates whether the command requires admin permissions.
     *
     * @var bool
     */
    protected $admin = false;

    /**
     * Indicates whether the command should be displayed in the commands list.
     *
     * @var bool
     */
    protected $hidden = false;

    /**
     * Handle the slash command.
     *
     * @param  Interaction  $interaction
     */
    public function handle($interaction): void
    {

        $this->modal('Submit Drop', $interaction)
            ->text('Test')
            ->components([
                TextInput::new('Teste', TextInput::STYLE_SHORT)
                    ->setCustomId($key ?? Str::camel('Teste'))
            ])
            ->components([
                [
                    'type' => 18,
                    'label' => 'File Upload',
                    'description' => 'Please upload a screenshot or other image that shows the bug you encountered.',
                    'component' => [
                        'type' => 19, // Type 19
                        'custom_id' => 'user_screenshot',
                        'min_values' => 1,
                        'max_values' => 3,
                        'required' => true
                    ]
                ]
            ])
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

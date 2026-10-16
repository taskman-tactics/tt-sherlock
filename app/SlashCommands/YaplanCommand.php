<?php

namespace App\SlashCommands;

use App\Laracord\Commands\SlashCommand;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Message\Component;
use Discord\Parts\Interactions\Interaction;

class YaplanCommand extends SlashCommand
{
    private const int FIELD_SIZE = 8;
    private const string MINE = '||<a:ya:1557774035167871146>||';
    private const string TILE = '||<:has:1557782211476979824>||';

    /**
     * The command name.
     *
     * @var string
     */
    protected $name = 'yaplan';

    /**
     * The command description.
     *
     * @var string
     */
    protected $description = 'Generate a Yaplan minefield.';

    /**
     * Handle the slash command.
     *
     * @param  Interaction  $interaction
     */
    public function handle($interaction): void
    {
        $field = array_fill(
            0,
            self::FIELD_SIZE,
            array_fill(0, self::FIELD_SIZE, self::TILE),
        );

        // add yap mine
        $field[rand(0, self::FIELD_SIZE - 1)][rand(0, self::FIELD_SIZE - 1)] = self::MINE;

        $fieldMessage = implode(
            PHP_EOL,
            array_map(fn (array $row) => implode('', $row), $field)
        );

        if (strlen($fieldMessage) <= 2000) {
            $interaction->respondWithMessage($fieldMessage);
        } else {
            $interaction->respondWithMessage(
                $this->message()
                    ->title("'Tis yapping time!")
                    ->content($fieldMessage)
                    ->build(),
            );
        }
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

<?php

namespace App\Laracord\Commands;

use App\Laracord\Discord\Modal;
use Discord\Parts\Interactions\Interaction;
use Illuminate\Support\Facades\Config;
use Laracord\Commands\SlashCommand as LaracordSlashCommand;

abstract class SlashCommand extends LaracordSlashCommand {
    public function getName(): string {
        return Config::string('discord.slash_prefix') . parent::getName();
    }

    public function modal(?string $title = null, ?Interaction $interaction = null): Modal {
        return Modal::make($title, $interaction);
    }
}

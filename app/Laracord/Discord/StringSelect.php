<?php

namespace App\Laracord\Discord;

use Discord\Builders\Components\StringSelect as DiscordStringSelect;

/**
 * DiscordPHP's StringSelect never emits required:false (isset($required) → always true),
 * but Discord modal selects default required to true — so min_values:0 needs an explicit false.
 */
class StringSelect extends DiscordStringSelect {
    private ?bool $modalRequired = null;

    public function setRequired(?bool $required = null): self {
        $this->modalRequired = $required;

        // Keep parent unset unless required is true; parent jsonSerialize only emits true.
        if ($required === true) {
            parent::setRequired(true);
        } else {
            parent::setRequired(null);
        }

        return $this;
    }

    public function jsonSerialize(): array {
        $content = parent::jsonSerialize();

        if ($this->modalRequired === false) {
            $content['required'] = false;
        }

        return $content;
    }
}

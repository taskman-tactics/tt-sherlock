<?php

namespace App\Laracord\Discord;

use Discord\Builders\Components\ActionRow;
use Discord\Builders\Components\ComponentObject;
use Discord\Builders\Components\FileUpload;
use Discord\Builders\Components\Label;
use Discord\Builders\Components\StringSelect;
use Exception;
use Illuminate\Support\Str;
use Laracord\Discord\Modal as LaracordModal;

class Modal extends LaracordModal
{
    /**
     * Retrieve the modal components.
     *
     * @throws Exception
     */
    public function getComponents(): array
    {
        $components = collect($this->components)
            ->map($this->wrapComponent(...));

        if ($components->isEmpty()) {
            throw new Exception('The modal must have at least one component.');
        }

        return $components->all();
    }

    /**
     * Add a file upload component to the modal.
     */
    public function fileUpload(
        string $label,
        ?string $key = null,
        ?string $description = null,
        ?int $minValues = null,
        ?int $maxValues = null,
        bool $required = false,
    ): self {
        $this->components[] = Label::new(
            $label,
            FileUpload::new($key ?? Str::camel($label))
                ->setMinValues($minValues)
                ->setMaxValues($maxValues)
                ->setRequired($required),
        )->setDescription($description);

        return $this;
    }

    /**
     * Add a file upload component to the modal.
     */
    public function stringSelect(
        string $label,
        ?string $key = null,
        ?string $description = null,
        ?array $options = null,
        ?int $minValues = null,
        ?int $maxValues = null,
        ?string $placeholder = null,
        ?bool $required = null,
    ): self {
        $this->components[] = Label::new(
            $label,
            StringSelect::new($key ?? Str::camel($label))
                ->setMinValues($minValues)
                ->setMaxValues($maxValues)
                ->setPlaceholder($placeholder)
                ->setOptions($options)
                ->setRequired($required),
        )->setDescription($description);

        return $this;
    }

    private function wrapComponent(ComponentObject $component): ComponentObject {
        if ($component instanceof Label || $component instanceof ActionRow) {
            return $component;
        }

        return ActionRow::new()->addComponent($component);
    }
}

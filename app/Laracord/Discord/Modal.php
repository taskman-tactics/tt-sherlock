<?php

namespace App\Laracord\Discord;

use Discord\Builders\Components\ActionRow;
use Discord\Builders\Components\Checkbox;
use Discord\Builders\Components\ComponentObject;
use Discord\Builders\Components\FileUpload;
use Discord\Builders\Components\Label;
use Discord\Builders\Components\TextDisplay;
use Discord\Builders\Components\TextInput;
use Exception;
use Illuminate\Support\Str;
use Laracord\Discord\Modal as LaracordModal;

class Modal extends LaracordModal {
    /**
     * Retrieve the modal components.
     *
     * @throws Exception
     */
    public function getComponents(): array {
        $components = collect($this->components)
            ->map($this->wrapComponent(...));

        if ($components->isEmpty()) {
            throw new Exception('The modal must have at least one component.');
        }

        return $components->all();
    }

    /**
     * Add a short text input wrapped in a Label (required for modern Discord modals).
     */
    public function text(
        string $label,
        ?string $key = null,
        ?int $minLength = null,
        ?int $maxLength = null,
        ?string $placeholder = null,
        ?string $value = null,
        bool $required = false,
    ): self {
        return $this->addLabeledTextInput(
            $label,
            TextInput::STYLE_SHORT,
            $key,
            $minLength,
            $maxLength,
            $placeholder,
            $value,
            $required,
        );
    }

    /**
     * Add a paragraph text input wrapped in a Label (required for modern Discord modals).
     *
     * Parent Laracord wraps TextInput in an ActionRow, which Discord has deprecated in
     * modals — values are dropped when other fields already use Labels.
     */
    public function paragraph(
        string $label,
        ?string $key = null,
        ?int $minLength = null,
        ?int $maxLength = null,
        ?string $placeholder = null,
        ?string $value = null,
        bool $required = false,
    ): self {
        return $this->addLabeledTextInput(
            $label,
            TextInput::STYLE_PARAGRAPH,
            $key,
            $minLength,
            $maxLength,
            $placeholder,
            $value,
            $required,
        );
    }

    /**
     * Add a read-only Text Display (markdown) to the modal.
     */
    public function textDisplay(string $content): self {
        $this->components[] = TextDisplay::new($content);

        return $this;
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
     * Add a checkbox component to the modal.
     */
    public function checkbox(
        string $label,
        ?string $key = null,
        ?string $description = null,
        ?bool $value = null,
    ): self {
        $this->components[] = Label::new(
            $label,
            Checkbox::new($key ?? Str::camel($label))
                ->setValue($value),
            $description,
        );

        return $this;
    }

    /**
     * Add a string select component to the modal.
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
        // Modal string selects default to required=true on Discord. Optional selects
        // (min_values 0) must send required:false — our StringSelect emits that;
        // DiscordPHP's does not.
        if ($required === null && $minValues === 0) {
            $required = false;
        }

        $select = StringSelect::new($key ?? Str::camel($label))
            ->setMinValues($minValues)
            ->setMaxValues($maxValues)
            ->setPlaceholder($placeholder)
            ->setOptions($options)
            ->setRequired($required);

        $this->components[] = Label::new($label, $select)->setDescription($description);

        return $this;
    }

    private function addLabeledTextInput(
        string $label,
        int $style,
        ?string $key,
        ?int $minLength,
        ?int $maxLength,
        ?string $placeholder,
        ?string $value,
        bool $required,
    ): self {
        $input = TextInput::new(null, $style, $key ?? Str::camel($label))
            ->setMinLength($minLength)
            ->setMaxLength($maxLength)
            ->setPlaceholder($placeholder)
            ->setValue($value)
            ->setRequired($required);

        $this->components[] = Label::new($label, $input);

        return $this;
    }

    private function wrapComponent(ComponentObject $component): ComponentObject {
        if ($component instanceof Label || $component instanceof ActionRow || $component instanceof TextDisplay) {
            return $component;
        }

        return ActionRow::new()->addComponent($component);
    }
}

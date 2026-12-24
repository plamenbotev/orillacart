<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** How a text or a heading looks, where it says so; else as the frame has it. */
final readonly class TextStyle
{
    public function __construct(
        public ?Align $align = null,
        /** "#rrggbb" */
        public ?string $color = null,
        public ?string $background = null,
    ) {}

    public static function from(PieceFields $fields): self
    {
        return new self($fields->align(), $fields->color('color'), $fields->color('background'));
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return array_filter(['align' => $this->align?->value, 'color' => $this->color, 'background' => $this->background], \is_string(...));
    }
}

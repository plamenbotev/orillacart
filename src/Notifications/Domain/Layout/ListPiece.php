<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** Points one under the other, numbered or not. */
final readonly class ListPiece implements EmailPiece
{
    use OnePiece;

    public const string TYPE = 'list';
    public const int MOST_ITEMS = 50;

    /** @param list<string> $items */
    public function __construct(
        public array $items,
        public bool $numbered = false,
    ) {}

    public static function from(PieceFields $fields): self
    {
        return new self($fields->texts('items', self::MOST_ITEMS), $fields->flag('numbered'));
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'items' => $this->items] + ($this->numbered ? ['numbered' => true] : []);
    }

    public function texts(): array
    {
        return $this->items;
    }

    public function withTexts(\Closure $words): self
    {
        return new self(array_map(static fn(string $item): string => EmailText::clean($words($item)), $this->items), $this->numbered);
    }
}

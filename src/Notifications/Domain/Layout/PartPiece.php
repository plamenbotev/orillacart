<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** Something the shop draws, by name: the order's items, its addresses, a gift card's code. */
final readonly class PartPiece implements EmailPiece
{
    use NoWords;
    use OnePiece;

    public const string TYPE = 'part';

    public function __construct(public string $part) {}

    public static function from(PieceFields $fields): self
    {
        return new self($fields->name('part'));
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'part' => $this->part];
    }
}

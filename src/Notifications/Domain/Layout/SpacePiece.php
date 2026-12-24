<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** Room between two pieces. */
final readonly class SpacePiece implements EmailPiece
{
    use NoWords;
    use OnePiece;

    public const string TYPE = 'space';
    public const int USUAL = 24;

    public function __construct(public int $height = self::USUAL) {}

    public static function from(PieceFields $fields): self
    {
        return new self($fields->number('height', 4, 120, self::USUAL));
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'height' => $this->height];
    }
}

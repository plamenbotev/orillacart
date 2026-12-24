<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A line across. */
final readonly class LinePiece implements EmailPiece
{
    use NoWords;
    use OnePiece;

    public const string TYPE = 'line';

    public function toArray(): array
    {
        return ['type' => self::TYPE];
    }
}

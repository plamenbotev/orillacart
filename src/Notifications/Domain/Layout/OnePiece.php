<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A piece with none in it. */
trait OnePiece
{
    public function all(): array
    {
        return [$this];
    }
}

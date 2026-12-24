<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A piece without words of its own. */
trait NoWords
{
    public function texts(): array
    {
        return [];
    }

    public function withTexts(\Closure $words): self
    {
        return $this;
    }
}

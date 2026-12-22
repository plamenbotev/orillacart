<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Records;

use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Extension\Data\StoreParts;

/** The parts of a tests' add-on, those that are on; one that is off is known by its title alone. */
final class PartsInMemory implements StoreParts
{
    /** @param list<StorePart> $parts */
    public function __construct(private readonly array $parts) {}

    public function parts(): array
    {
        return $this->parts;
    }

    public function titles(): array
    {
        return array_column($this->parts, 'title', 'name') + ['off' => 'Switched off'];
    }
}

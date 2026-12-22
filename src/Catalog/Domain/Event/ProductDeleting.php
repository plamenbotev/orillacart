<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain\Event;

use OrillaCart\Shared\Domain\Event\DomainEvent;

/** A product is about to be deleted for good, before anything of it goes: whoever must keep it refuses with a RuleViolation. */
final readonly class ProductDeleting implements DomainEvent
{
    public function __construct(public int $productId) {}
}

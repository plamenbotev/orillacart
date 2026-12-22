<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain\Event;

use OrillaCart\Shared\Domain\Event\DomainEvent;

/**
 * An order is written and about to be kept, inside its transaction: what it was priced on the promise of is taken now,
 * and whoever cannot give it refuses the order with a RuleViolation. Everyone else hears of OrderPlaced, once it is.
 */
final readonly class OrderPlacing implements DomainEvent
{
    public function __construct(public int $orderId) {}
}

<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain\Event;

use OrillaCart\Shared\Domain\Event\DomainEvent;

/**
 * Someone is about to cancel an order, inside the change's transaction and before anything changes: whoever must keep
 * it refuses with a RuleViolation. Not sent when the shop records that the payment failed, was given up or never came.
 */
final readonly class OrderCancelling implements DomainEvent
{
    public function __construct(public int $orderId) {}
}

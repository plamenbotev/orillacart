<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * An order to collect from one of the shop's places is ready there: the customer can come for it. Announced as the
 * action orillacart_order_ready_for_pickup with the order number, each time the shop says so.
 */
final readonly class OrderReadyForPickup implements PublicEvent
{
    public function __construct(public int $orderId) {}

    public function hookName(): string
    {
        return 'order_ready_for_pickup';
    }

    public function hookArguments(): array
    {
        return [$this->orderId];
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * The shop has a new customer account: they confirmed their email, or the shop made it for them. Announced as the action
 * orillacart_customer_registered with the customer's id.
 */
final readonly class CustomerRegistered implements PublicEvent
{
    public function __construct(public int $customerId) {}

    public function hookName(): string
    {
        return 'customer_registered';
    }

    public function hookArguments(): array
    {
        return [$this->customerId];
    }
}

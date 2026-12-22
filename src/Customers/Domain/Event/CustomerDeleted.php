<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * A customer's WordPress account was deleted. What they bought stays; what only made sense with the account goes.
 * Announced as the action orillacart_customer_deleted with the id the account had.
 */
final readonly class CustomerDeleted implements PublicEvent
{
    public function __construct(public int $customerId) {}

    public function hookName(): string
    {
        return 'customer_deleted';
    }

    public function hookArguments(): array
    {
        return [$this->customerId];
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain;

interface AgentCheckoutRepository
{
    public function find(string $id): ?AgentCheckout;

    /** The open session of a cart, if an agent made it. */
    public function forCart(int $cartId): ?AgentCheckout;

    /**
     * Every session kept, for finding a person's: the buyer is sealed, so no query finds an email, and sessions
     * are few, gone a day after they end.
     *
     * @return iterable<AgentCheckout>
     */
    public function all(): iterable;

    /** @return list<AgentCheckout> the sessions an order completed */
    public function ofOrder(int $orderId): array;

    public function save(AgentCheckout $checkout): void;

    /** @return int how many sessions over for a day were removed */
    public function forgetOlderThan(\DateTimeImmutable $before): int;
}

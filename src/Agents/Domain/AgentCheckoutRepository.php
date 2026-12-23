<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain;

interface AgentCheckoutRepository
{
    public function find(string $id): ?AgentCheckout;

    /** The session a buyer's link names (AgentCheckout::handoverId()). */
    public function forHandover(string $handoverId): ?AgentCheckout;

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

    /** Removes the sessions that ended before then and became no order. */
    public function forgetOlderThan(\DateTimeImmutable $before): int;

    /**
     * @return list<AgentCheckout> the sessions that ended before then, became an order, and still hold what they
     *                             showed of the buyer
     */
    public function orderedBefore(\DateTimeImmutable $before, int $limit): array;

    /**
     * Makes a checkout of a session that is a cart, in one step the database decides.
     *
     * @return bool false when it was a checkout already: another request made it one at the same moment
     */
    public function leaveCartStage(AgentCheckout $session, \DateTimeImmutable $now): bool;

    /** Removes the sessions of an order that is no more. */
    public function forgetOfOrder(int $orderId): void;
}

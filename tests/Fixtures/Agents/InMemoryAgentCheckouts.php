<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

/**
 * Shoppers' agents' checkout sessions, in memory. Given the shop's transactions, a session saved outside one fails
 * the test, as the database's flush does.
 */
final class InMemoryAgentCheckouts implements AgentCheckoutRepository
{
    /** @var array<string, AgentCheckout> by id */
    public array $sessions = [];

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function find(string $id): ?AgentCheckout
    {
        return $this->sessions[$id] ?? null;
    }

    public function forCart(int $cartId): ?AgentCheckout
    {
        foreach ($this->sessions as $session) {
            if ($session->shopCartId() === $cartId && !$session->isFinal()) {
                return $session;
            }
        }

        return null;
    }

    public function all(): iterable
    {
        return array_values($this->sessions);
    }

    public function ofOrder(int $orderId): array
    {
        return array_values(array_filter($this->sessions, static fn(AgentCheckout $session): bool => $session->orderId() === $orderId));
    }

    public function save(AgentCheckout $checkout): void
    {
        MappedKeys::refuseDuplicate($checkout, $this->sessions);
        $this->transactions?->written('An agent\'s checkout session');
        $this->sessions[$checkout->id()] = $checkout;
    }

    public function forgetOlderThan(\DateTimeImmutable $before): int
    {
        $this->transactions?->written('An agent\'s checkout session');
        $old = array_filter($this->sessions, static fn(AgentCheckout $session): bool => $session->orderId() === null && $session->isFinal() && $session->expiresAt() < $before);
        $this->sessions = array_diff_key($this->sessions, $old);

        return \count($old);
    }

    public function orderedBefore(\DateTimeImmutable $before, int $limit): array
    {
        return \array_slice(array_values(array_filter($this->sessions, static fn(AgentCheckout $session): bool => $session->orderId() !== null && $session->expiresAt() < $before && $session->buyer() !== [])), 0, $limit);
    }

    public function leaveCartStage(AgentCheckout $session, \DateTimeImmutable $now): bool
    {
        if (!$session->isCart()) {
            return false;
        }
        $session->leftCartStage($now);
        $this->save($session);

        return true;
    }

    public function forgetOfOrder(int $orderId): void
    {
        $this->transactions?->written('An agent\'s checkout session');
        $this->sessions = array_filter($this->sessions, static fn(AgentCheckout $session): bool => $session->orderId() !== $orderId);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

/**
 * Shoppers' agents' checkout sessions, in memory, as MySQL keeps them (PLAN 1160): a cart's newest session whatever
 * it became, every session oldest first, those ended by their time forgotten as those ended by the agent are. Given
 * the shop's transactions, a session changed outside one fails the test, as the database's flush does.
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

    public function forHandover(string $handoverId): ?AgentCheckout
    {
        return array_find($this->sessions, static fn(AgentCheckout $session): bool => $session->handoverId() === $handoverId);
    }

    public function forCart(int $cartId): ?AgentCheckout
    {
        $ofCart = array_values(array_filter($this->all(), static fn(AgentCheckout $session): bool => $session->shopCartId() === $cartId));

        return $ofCart === [] ? null : $ofCart[\count($ofCart) - 1];
    }

    /** @return list<AgentCheckout> oldest first */
    public function all(): array
    {
        $created = new \ReflectionProperty(AgentCheckout::class, 'createdAt');
        $sessions = array_values($this->sessions);
        usort($sessions, static fn(AgentCheckout $a, AgentCheckout $b): int => $created->getValue($a) <=> $created->getValue($b));

        return $sessions;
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
        $old = array_filter($this->sessions, static fn(AgentCheckout $session): bool => $session->orderId() === null && $session->expiresAt() < $before);
        $this->sessions = array_diff_key($this->sessions, $old);

        return \count($old);
    }

    public function orderedBefore(\DateTimeImmutable $before, int $limit): array
    {
        $found = array_values(array_filter($this->sessions, static fn(AgentCheckout $session): bool => $session->orderId() !== null && $session->expiresAt() < $before && $session->shown() !== null));
        usort($found, static fn(AgentCheckout $a, AgentCheckout $b): int => $a->expiresAt() <=> $b->expiresAt());

        return \array_slice($found, 0, $limit);
    }

    public function leaveCartStage(AgentCheckout $session, \DateTimeImmutable $now): bool
    {
        $this->transactions?->written('An agent\'s checkout session');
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

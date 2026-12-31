<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Ordering;

use OrillaCart\Ordering\Domain\DownloadGrant;
use OrillaCart\Ordering\Domain\DownloadGrantRepository;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/**
 * Finds grants through the orders that hold them, numbering new ones as the database does. Given the shop's
 * transactions, a write outside one fails, as the table's statements do (PLAN 1194); what it rolls back is the
 * orders' to roll back, which hold the grants, and a number once given is not given again, as AUTO_INCREMENT's.
 */
final class InMemoryDownloadGrantRepository implements DownloadGrantRepository
{
    public ?ImmediateTransactions $transactions = null;

    private int $nextId = 1;

    public function __construct(private readonly InMemoryOrderRepository $orders) {}

    public function findByToken(string $token): ?DownloadGrant
    {
        foreach ($this->all() as $grant) {
            if ($grant->token() === $token) {
                return $grant;
            }
        }

        return null;
    }

    public function consume(DownloadGrant $grant, \DateTimeImmutable $at, string $by = '', int $until = 0): bool
    {
        $this->transactions?->written('A download grant');
        $remaining = $grant->remaining();
        if ($remaining !== null && $remaining < 1) {
            return false;
        }
        new \ReflectionProperty(DownloadGrant::class, 'remaining')->setValue($grant, $remaining === null ? null : $remaining - 1);
        $first = $grant->firstDownloadedAt();
        if ($grant->downloads() === 0 || ($first !== null && $first > $at)) {
            new \ReflectionProperty(DownloadGrant::class, 'firstDownloadedAt')->setValue($grant, $at);
        }
        new \ReflectionProperty(DownloadGrant::class, 'downloads')->setValue($grant, $grant->downloads() + 1);
        new \ReflectionProperty(DownloadGrant::class, 'lastDownloadedAt')->setValue($grant, $at);
        new \ReflectionProperty(DownloadGrant::class, 'lastDownloadedBy')->setValue($grant, $by);
        new \ReflectionProperty(DownloadGrant::class, 'resumesLeft')->setValue($grant, DownloadGrant::RESUMES);
        new \ReflectionProperty(DownloadGrant::class, 'sentUntil')->setValue($grant, $until);

        return true;
    }

    public function resume(DownloadGrant $grant, string $by, int $least = \PHP_INT_MAX, int $until = 0): bool
    {
        $this->transactions?->written('A download grant');
        if ($grant->resumesLeft() < 1 || $grant->lastDownloadedBy() !== $by || $grant->sentUntil() > $least) {
            return false;
        }
        new \ReflectionProperty(DownloadGrant::class, 'resumesLeft')->setValue($grant, $grant->resumesLeft() - 1);
        new \ReflectionProperty(DownloadGrant::class, 'sentUntil')->setValue($grant, max($grant->sentUntil(), $until));

        return true;
    }

    public function sentOnly(DownloadGrant $grant, int $until): void
    {
        $this->transactions?->written('A download grant');
        if ($grant->sentUntil() > $until) {
            new \ReflectionProperty(DownloadGrant::class, 'sentUntil')->setValue($grant, $until);
        }
    }

    public function ofCustomer(int $customerId): array
    {
        // As MySQL's: orders being fulfilled or done, newest first, then each grant in its order's lines.
        $grants = array_values(array_filter($this->all(), static fn(DownloadGrant $grant): bool => $grant->order()->customerId() === $customerId
            && \in_array($grant->order()->status(), [OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Completed], true)));
        usort($grants, static fn(DownloadGrant $a, DownloadGrant $b): int => [$b->order()->id(), $a->linePosition(), $a->id()] <=> [$a->order()->id(), $b->linePosition(), $b->id()]);

        return $grants;
    }

    public function isStorageKeyUsed(string $storageKey): bool
    {
        // A grant keeps its file's key when the line's list of files changed since (PLAN 1147), as the database's.
        foreach ($this->all() as $grant) {
            if ($grant->storageKey() === $storageKey) {
                return true;
            }
        }
        foreach ($this->orders->orders as $order) {
            foreach ($order->lines() as $line) {
                foreach ($line->downloads() as $file) {
                    if ($file->storageKey === $storageKey) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** @return list<DownloadGrant> */
    private function all(): array
    {
        $id = new \ReflectionProperty(DownloadGrant::class, 'id');
        $grants = array_merge(...array_map(static fn(Order $order): array => $order->grants(), array_values($this->orders->orders)));
        foreach ($grants as $grant) {
            if ($id->getValue($grant) === null) {
                $id->setValue($grant, $this->nextId++);
            }
        }

        return $grants;
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Payment\Domain\RefundStatus;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryRefundRepository implements RefundRepository
{
    /** @var array<int, Refund> */
    public array $refunds = [];
    private int $nextId = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function find(int $id, bool $lock = false): ?Refund
    {
        if ($lock) {
            $this->transactions?->locked("refund:{$id}");
        }

        return $this->refunds[$id] ?? null;
    }

    public function findByProviderReference(string $gateway, string $reference): ?Refund
    {
        foreach ($this->refunds as $refund) {
            if ($refund->gateway() === $gateway && $refund->providerReference() === $reference) {
                return $refund;
            }
        }

        return null;
    }

    public function ofOrder(int $orderId): array
    {
        return array_values(array_filter($this->refunds, static fn(Refund $refund): bool => $refund->orderId() === $orderId));
    }

    public function unsettled(\DateTimeImmutable $sentBefore, int $limit): array
    {
        $open = array_values(array_filter($this->refunds, static fn(Refund $refund): bool => $refund->status() === RefundStatus::Accepted || ($refund->status() === RefundStatus::Pending && $refund->createdAt() <= $sentBefore)));
        // As the database sorts them: never checked first (NULL first ascending), then the longest ago, then by id.
        $checked = new \ReflectionProperty(Refund::class, 'checkedAt');
        usort($open, static fn(Refund $a, Refund $b): int => [$checked->getValue($a) !== null, $checked->getValue($a), $a->id()] <=> [$checked->getValue($b) !== null, $checked->getValue($b), $b->id()]);

        return \array_slice($open, 0, $limit);
    }

    public function save(Refund $refund): void
    {
        $this->transactions?->written('A refund');
        MappedKeys::refuseDuplicate($refund, $this->refunds);
        $id = new \ReflectionProperty(Refund::class, 'id');
        if ($id->getValue($refund) === null) {
            $id->setValue($refund, $this->nextId++);
        }
        $this->refunds[$refund->id()] = $refund;
    }

    public function remove(Refund $refund): void
    {
        $this->transactions?->written('A refund');
        unset($this->refunds[$refund->id()]);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryPaymentRepository implements PaymentRepository
{
    /** @var array<int, Payment> */
    public array $payments = [];
    private int $nextId = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function find(int $id, bool $lock = false): ?Payment
    {
        if ($lock) {
            $this->transactions?->lockedFirst("payment:{$id}");
        }

        $payment = $this->payments[$id] ?? null;

        return $lock || $payment === null ? $payment : $this->read($payment);
    }

    /** Letter case aside, as the column's _ci collation compares (PLAN 1160). */
    public function findByReference(string $gateway, string $reference): ?Payment
    {
        foreach ($this->payments as $payment) {
            if (MappedKeys::same($payment->gateway(), $gateway) && $payment->reference() !== null && MappedKeys::same($payment->reference(), $reference)) {
                return $this->read($payment);
            }
        }

        return null;
    }

    public function findByTransaction(string $gateway, string $transactionId): ?Payment
    {
        foreach ($this->payments as $payment) {
            if (MappedKeys::same($payment->gateway(), $gateway) && $payment->transactionId() !== null && MappedKeys::same($payment->transactionId(), $transactionId)) {
                return $this->read($payment);
            }
        }

        return null;
    }

    public function ofOrder(int $orderId): array
    {
        return array_map($this->read(...), array_values(array_filter($this->payments, static fn(Payment $payment): bool => $payment->orderId() === $orderId)));
    }

    /** A payment read without a lock, as the transactions keep it: locked later in the same one is refused (PLAN 1127). */
    private function read(Payment $payment): Payment
    {
        $this->transactions?->read("payment:{$payment->id()}");

        return $payment;
    }

    public function openBetween(\DateTimeImmutable $from, \DateTimeImmutable $until, int $limit): array
    {
        $open = array_values(array_filter($this->payments, static fn(Payment $payment): bool => $payment->status() === PaymentStatus::Pending && $payment->reference() !== null && $payment->createdAt() >= $from && $payment->createdAt() <= $until));
        // As the database sorts them: never checked first (NULL first ascending), then the longest ago, then by id.
        $checked = new \ReflectionProperty(Payment::class, 'checkedAt');
        usort($open, static fn(Payment $a, Payment $b): int => [$checked->getValue($a) !== null, $checked->getValue($a), $a->id()] <=> [$checked->getValue($b) !== null, $checked->getValue($b), $b->id()]);

        return \array_slice($open, 0, $limit);
    }

    public function save(Payment $payment): void
    {
        $this->transactions?->written('A payment');
        MappedKeys::refuseDuplicate($payment, $this->payments);
        $id = new \ReflectionProperty(Payment::class, 'id');
        if ($id->getValue($payment) === null) {
            $id->setValue($payment, $this->nextId++);
        }
        $this->payments[$payment->id()] = $payment;
    }

    public function remove(Payment $payment): void
    {
        $this->transactions?->written('A payment');
        unset($this->payments[$payment->id()]);
    }
}

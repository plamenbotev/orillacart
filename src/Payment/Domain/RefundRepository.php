<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Domain;

interface RefundRepository
{
    /**
     * @param bool $lock whether to lock the row until the transaction ends (SELECT … FOR UPDATE); only inside a
     *                   transaction
     */
    public function find(int $id, bool $lock = false): ?Refund;

    /** @param bool $lock as find()'s: what the transaction then changes is read locked the first time */
    public function findByProviderReference(string $gateway, string $reference, bool $lock = false): ?Refund;

    /**
     * @param bool $lock as find()'s
     *
     * @return list<Refund> oldest first
     */
    public function ofOrder(int $orderId, bool $lock = false): array;

    /**
     * Refunds the hourly check asks the providers about: those a provider accepted to finish later, and those sent
     * before $sentBefore whose answer never came. The least recently checked first, never checked before all.
     *
     * @return list<Refund>
     */
    public function unsettled(\DateTimeImmutable $sentBefore, int $limit): array;

    public function save(Refund $refund): void;

    /** Only with its order, when a test order goes (design 62): a sale's refunds are the books'. */
    public function remove(Refund $refund): void;
}

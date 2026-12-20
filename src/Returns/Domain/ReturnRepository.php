<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Domain;

interface ReturnRepository
{
    /** @param bool $lock read again under a write lock, inside a transaction: for a change to it */
    public function find(int $id, bool $lock = false): ?ItemReturn;

    /**
     * @param bool $lock locked until the transaction ends, at this first read of them (PLAN 1127); only inside one
     *
     * @return list<ItemReturn> the order's, oldest first
     */
    public function forOrder(int $orderId, bool $lock = false): array;

    /** Whether one of the order's returns waits for its refund, read without reading the returns (PLAN 1127). */
    public function refunding(int $orderId): bool;

    /**
     * @return list<int> ids of the orders with a return still open (requested, approved, received or being refunded)
     */
    public function orderIds(): array;

    public function save(ItemReturn $return): void;
}

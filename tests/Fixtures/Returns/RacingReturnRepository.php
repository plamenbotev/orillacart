<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Returns;

use OrillaCart\Returns\Domain\ItemReturn;
use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/**
 * Another request's return repository: the first time a return is read under the lock, other work (the other
 * request's, which held the lock first) runs before the read, as it would have in the database.
 */
final class RacingReturnRepository implements ReturnRepository
{
    /** @var (\Closure(): mixed)|null */
    private ?\Closure $beforeLockedRead;

    /** @param ImmediateTransactions|null $transactions the first request's run apart from the second's, as another request's */
    public function __construct(private readonly ReturnRepository $inner, \Closure $beforeLockedRead, private readonly ?ImmediateTransactions $transactions = null)
    {
        $this->beforeLockedRead = $beforeLockedRead;
    }

    public function find(int $id, bool $lock = false): ?ItemReturn
    {
        if ($lock && $this->beforeLockedRead !== null) {
            $first = $this->beforeLockedRead;
            $this->beforeLockedRead = null;
            $this->transactions === null ? $first() : $this->transactions->apart($first);
        }

        return $this->inner->find($id, $lock);
    }

    public function forOrder(int $orderId, bool $lock = false): array
    {
        return $this->inner->forOrder($orderId, $lock);
    }

    public function refunding(int $orderId): bool
    {
        return $this->inner->refunding($orderId);
    }

    public function orderIds(): array
    {
        return $this->inner->orderIds();
    }

    public function save(ItemReturn $return): void
    {
        $this->inner->save($return);
    }
}

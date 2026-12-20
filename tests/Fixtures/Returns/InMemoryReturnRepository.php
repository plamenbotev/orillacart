<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Returns;

use OrillaCart\Returns\Domain\ItemReturn;
use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Returns\Domain\ReturnStatus;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryReturnRepository implements ReturnRepository
{
    /** @var array<int, ItemReturn> */
    private array $returns = [];
    private int $nextId = 1;

    /** As strict as the database: written inside a transaction, locked at the first read (PLAN 1127). */
    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function find(int $id, bool $lock = false): ?ItemReturn
    {
        if ($lock) {
            $this->transactions?->locked("return:{$id}");

            return $this->returns[$id] ?? null;
        }

        return $this->read($this->returns[$id] ?? null);
    }

    /** A return read without a lock, as the transactions keep it: locked later in the same one is refused. */
    private function read(?ItemReturn $return): ?ItemReturn
    {
        if ($return !== null) {
            $this->transactions?->read("return:{$return->id()}");
        }

        return $return;
    }

    public function orderIds(): array
    {
        return array_values(array_unique(array_map(static fn(ItemReturn $return): int => $return->orderId(), array_filter($this->returns, static fn(ItemReturn $return): bool => $return->status()->holdsItems()))));
    }

    public function forOrder(int $orderId, bool $lock = false): array
    {
        $found = array_values(array_filter($this->returns, static fn(ItemReturn $return): bool => $return->orderId() === $orderId));
        // As the database sorts them: by when they were asked for, then by id (PLAN 1160).
        usort($found, static fn(ItemReturn $a, ItemReturn $b): int => [$a->requestedAt(), $a->id()] <=> [$b->requestedAt(), $b->id()]);
        if ($lock) {
            foreach ($found as $return) {
                $this->transactions?->locked("return:{$return->id()}");
            }

            return $found;
        }

        return array_values(array_filter(array_map($this->read(...), $found)));
    }

    public function refunding(int $orderId): bool
    {
        return array_any($this->returns, static fn(ItemReturn $return): bool => $return->orderId() === $orderId && $return->status() === ReturnStatus::Refunding);
    }

    public function save(ItemReturn $return): void
    {
        $this->transactions?->written('A return');
        MappedKeys::refuseTooLong($return);
        if (!\in_array($return, $this->returns, true)) {
            $id = $this->nextId++;
            new \ReflectionProperty(ItemReturn::class, 'id')->setValue($return, $id);
            $this->returns[$id] = $return;
        }
    }
}

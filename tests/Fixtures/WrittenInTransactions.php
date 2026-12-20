<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

/**
 * An in-memory store as strict as the database's (design 79, PLAN 1121): given the shop's transactions, a write
 * made outside one fails, as every change of the shop runs in a transaction; and a transaction whose work throws
 * rolls the store back to what it held when the transaction began, as MySQL does (PLAN 1144).
 */
trait WrittenInTransactions
{
    public ?ImmediateTransactions $transactions = null {
        set(?ImmediateTransactions $value) {
            $this->transactions = $value;
            $value?->keeps($this);
        }
    }

    private function written(string $what): void
    {
        $this->transactions?->written($what);
    }
}

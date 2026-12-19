<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

/**
 * An in-memory store as strict as the database's (design 79, PLAN 1121): given the shop's transactions, a write
 * made outside one fails, as every change of the shop runs in a transaction.
 */
trait WrittenInTransactions
{
    public ?ImmediateTransactions $transactions = null;

    private function written(string $what): void
    {
        $this->transactions?->written($what);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

/**
 * For a fake that sends something out of the shop (a mail): given the test's transactions, what it sends inside one
 * is recorded once that transaction is kept and never when it rolls back, as the shop's mail outbox does (design 79).
 */
trait SentWithTransactions
{
    public ?ImmediateTransactions $transactions = null;

    /** @param \Closure(): void $record */
    private function whenSent(\Closure $record): void
    {
        if ($this->transactions === null) {
            $record();

            return;
        }
        $this->transactions->whenKept($record);
    }
}

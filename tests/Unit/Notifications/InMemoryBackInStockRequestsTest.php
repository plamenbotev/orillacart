<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\BackInStockRequests;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Notifications\BackInStockRequestsContract;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryBackInStockRequests;

/** The tests' requests to hear an item is back, to the same contract as MySQL's (DoctrineBackInStockRequestsTest). */
final class InMemoryBackInStockRequestsTest extends BackInStockRequestsContract
{
    private ImmediateTransactions $transactions;
    private InMemoryBackInStockRequests $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryBackInStockRequests();
        $this->store->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function requests(): BackInStockRequests
    {
        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}

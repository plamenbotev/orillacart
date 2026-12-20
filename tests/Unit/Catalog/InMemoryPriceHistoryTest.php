<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\PriceHistoryRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryPriceHistory;
use OrillaCart\Tests\Fixtures\Catalog\PriceHistoryRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' prices shown before, to the same contract as MySQL's (DoctrinePriceHistoryRepositoryTest). */
final class InMemoryPriceHistoryTest extends PriceHistoryRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryPriceHistory $history;

    protected function setUp(): void
    {
        $this->history = new InMemoryPriceHistory($this->transactions = new ImmediateTransactions());
    }

    protected function history(): PriceHistoryRepository
    {
        return $this->history;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}

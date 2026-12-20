<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Inventory;

use OrillaCart\Inventory\Domain\StockLevelRepository;
use OrillaCart\Inventory\Domain\StockroomRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockLevelRepository;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockroomRepository;
use OrillaCart\Tests\Fixtures\Inventory\StockLevelRepositoryContract;

/** The tests' stock levels, to the same contract as MySQL's (DoctrineStockLevelRepositoryTest). */
final class InMemoryStockLevelRepositoryTest extends StockLevelRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryStockLevelRepository $levels;
    private InMemoryStockroomRepository $stockrooms;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->levels = new InMemoryStockLevelRepository($this->transactions);
        $this->stockrooms = new InMemoryStockroomRepository($this->levels->removeStockroom(...));
        $this->stockrooms->transactions = $this->transactions;
    }

    protected function stockrooms(): StockroomRepository
    {
        return $this->stockrooms;
    }

    protected function levels(): StockLevelRepository
    {
        return $this->levels;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}

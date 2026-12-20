<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Inventory;

use OrillaCart\Inventory\Domain\StockMovementRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockMovements;
use OrillaCart\Tests\Fixtures\Inventory\StockMovementRepositoryContract;

/** The tests' stock movements, to the same contract as MySQL's (DoctrineStockMovementsTest). */
final class InMemoryStockMovementsTest extends StockMovementRepositoryContract
{
    private InMemoryStockMovements $movements;
    private ImmediateTransactions $transactions;

    protected function setUp(): void
    {
        $this->movements = new InMemoryStockMovements();
        $this->movements->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function movements(): StockMovementRepository
    {
        return $this->movements;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}

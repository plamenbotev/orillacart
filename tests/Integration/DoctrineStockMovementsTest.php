<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Inventory\Domain\StockMovementRepository;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockMovements;
use OrillaCart\Tests\Fixtures\Inventory\StockMovementRepositoryContract;

/** The stock movements in MySQL, to the same contract as the tests' (InMemoryStockMovementsTest). */
final class DoctrineStockMovementsTest extends StockMovementRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function movements(): StockMovementRepository
    {
        return new DoctrineStockMovements($this->entities(), $this->loaded());
    }

    /** The contracts' items are numbered from 9 160 000, their stockrooms named "Contract 1160 …". */
    private function clean(): void
    {
        $this->deleteOwn('stock_movements', 'item_id BETWEEN %d AND %d', 9_160_000, 9_160_999);
        $this->deleteOwn('stock_levels', 'item_id BETWEEN %d AND %d', 9_160_000, 9_160_999);
        $this->deleteOwn('stockrooms', 'name LIKE %s', 'Contract 1160 %');
    }
}

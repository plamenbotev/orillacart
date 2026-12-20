<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Inventory\Domain\StockMovementRepository;
use OrillaCart\Tests\Fixtures\Inventory\StockMovementRepositoryContract;

/** The stock movements in MySQL, to the same contract as the tests' (InMemoryStockMovementsTest). */
final class DoctrineStockMovementsTest extends StockMovementRepositoryContract
{
    use InventoryInMySql;

    protected function movements(): StockMovementRepository
    {
        return $this->movementsInMySql();
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Inventory\Domain\StockLevelRepository;
use OrillaCart\Inventory\Domain\StockroomRepository;
use OrillaCart\Tests\Fixtures\Inventory\StockLevelRepositoryContract;

/** The stock levels in MySQL, to the same contract as the tests' (InMemoryStockLevelRepositoryTest). */
final class DoctrineStockLevelRepositoryTest extends StockLevelRepositoryContract
{
    use InventoryInMySql;

    protected function levels(): StockLevelRepository
    {
        return $this->levelsInMySql();
    }

    protected function stockrooms(): StockroomRepository
    {
        return $this->stockroomsInMySql();
    }
}

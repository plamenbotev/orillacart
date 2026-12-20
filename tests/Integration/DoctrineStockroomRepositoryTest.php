<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Inventory\Domain\StockLevelRepository;
use OrillaCart\Inventory\Domain\StockroomRepository;
use OrillaCart\Tests\Fixtures\Inventory\StockroomRepositoryContract;

/** The stockrooms in MySQL, to the same contract as the tests' (InMemoryStockroomRepositoryTest). */
final class DoctrineStockroomRepositoryTest extends StockroomRepositoryContract
{
    use InventoryInMySql;

    protected function stockrooms(): StockroomRepository
    {
        return $this->stockroomsInMySql();
    }

    protected function levels(): StockLevelRepository
    {
        return $this->levelsInMySql();
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Inventory\Domain\StockLevelRepository;
use OrillaCart\Inventory\Domain\StockroomRepository;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockLevelRepository;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockroomRepository;
use OrillaCart\Tests\Fixtures\Inventory\StockroomRepositoryContract;

/** The stockrooms in MySQL, to the same contract as the tests' (InMemoryStockroomRepositoryTest). */
final class DoctrineStockroomRepositoryTest extends StockroomRepositoryContract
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

    protected function stockrooms(): StockroomRepository
    {
        return new DoctrineStockroomRepository($this->entities());
    }

    protected function levels(): StockLevelRepository
    {
        return new DoctrineStockLevelRepository($this->entities(), $this->loaded(), $this->transactions());
    }

    /** The contracts' items are numbered from 9 160 000, their stockrooms named "Contract 1160 …". */
    private function clean(): void
    {
        $this->deleteOwn('stock_movements', 'item_id BETWEEN %d AND %d', 9_160_000, 9_160_999);
        $this->deleteOwn('stock_levels', 'item_id BETWEEN %d AND %d', 9_160_000, 9_160_999);
        $this->deleteOwn('stockrooms', 'name LIKE %s', 'Contract 1160 %');
    }
}

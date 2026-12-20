<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Domain\PriceHistoryRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrinePriceHistoryRepository;
use OrillaCart\Tests\Fixtures\Catalog\PriceHistoryRepositoryContract;

/** The prices shown before in MySQL, to the same contract as the tests' (InMemoryPriceHistoryTest). */
final class DoctrinePriceHistoryRepositoryTest extends PriceHistoryRepositoryContract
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

    protected function history(): PriceHistoryRepository
    {
        return new DoctrinePriceHistoryRepository($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('price_history', 'item LIKE %s OR item LIKE %s', 'product:9160%', 'variation:9160%');
    }
}

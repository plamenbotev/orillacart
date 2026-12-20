<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\BackInStockRequests;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineBackInStockRequests;
use OrillaCart\Tests\Fixtures\Notifications\BackInStockRequestsContract;

/** The requests to hear an item is back in MySQL, to the same contract as the tests' (InMemoryBackInStockRequestsTest). */
final class DoctrineBackInStockRequestsTest extends BackInStockRequestsContract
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

    protected function requests(): BackInStockRequests
    {
        return new DoctrineBackInStockRequests($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('back_in_stock', 'email LIKE %s', 'contract-1160-%');
    }
}

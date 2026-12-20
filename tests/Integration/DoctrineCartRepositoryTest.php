<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Infrastructure\Doctrine\DoctrineCartRepository;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Tests\Fixtures\Cart\CartRepositoryContract;

/** The carts in MySQL, to the same contract as the tests' (InMemoryCartRepositoryTest). */
final class DoctrineCartRepositoryTest extends CartRepositoryContract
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

    protected function carts(): CartRepository
    {
        return new DoctrineCartRepository($this->entities(), new DoctrineLoadedEntities($this->entities()));
    }

    /** This contract's carts: its customers', and those it changed last before 2000. */
    private function clean(): void
    {
        $this->deleteOwn('carts', 'customer_id >= %d OR updated_at < %s', 2_000_000_000, '2000-01-01');
    }
}

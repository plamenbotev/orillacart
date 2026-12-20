<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Domain\AbandonedCartRepository;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Infrastructure\Doctrine\DoctrineAbandonedCartRepository;
use OrillaCart\Cart\Infrastructure\Doctrine\DoctrineCartRepository;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Tests\Fixtures\Cart\AbandonedCartRepositoryContract;

/** The carts left at checkout in MySQL, to the same contract as the tests' (InMemoryAbandonedCartRepositoryTest). */
final class DoctrineAbandonedCartRepositoryTest extends AbandonedCartRepositoryContract
{
    use RereadEntities;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function abandoned(): AbandonedCartRepository
    {
        return new DoctrineAbandonedCartRepository($this->entities(), new DoctrineLoadedEntities($this->entities()));
    }

    protected function carts(): CartRepository
    {
        return new DoctrineCartRepository($this->entities(), new DoctrineLoadedEntities($this->entities()));
    }

    /** This contract's records: those in XTS or left before 2000, and the carts it changed last before then. */
    private function clean(): void
    {
        $this->deleteOwn('abandoned_carts', "currency = 'XTS' OR abandoned_at < '2000-01-01'");
        $this->deleteOwn('carts', "updated_at < '2000-01-01'");
    }
}

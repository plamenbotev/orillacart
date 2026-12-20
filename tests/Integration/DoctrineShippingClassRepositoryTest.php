<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineShippingClassRepository;
use OrillaCart\Tests\Fixtures\Shipping\ShippingClassRepositoryContract;

/** The shipping classes in MySQL, to the same contract as the tests' (InMemoryShippingClassRepositoryTest). */
final class DoctrineShippingClassRepositoryTest extends ShippingClassRepositoryContract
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

    protected function classes(): ShippingClassRepository
    {
        return new DoctrineShippingClassRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('shipping_classes', 'name LIKE %s', 'Contract class %');
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineAttributeSetRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\ProductRepositoryContract;

/**
 * The products in MySQL, to the same contract as the tests' (InMemoryProductRepositoryTest). The run's products
 * have ids of their own block, with no post: what they hold (variations, attributes, SKUs, marks, downloads) goes
 * with them; its attribute sets go by their names.
 */
final class DoctrineProductRepositoryTest extends ProductRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function products(): ProductRepository
    {
        return new DoctrineProductRepository($this->entities());
    }

    protected function sets(): AttributeSetRepository
    {
        return new DoctrineAttributeSetRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('products', 'id BETWEEN %d AND %d', $this->firstId(), $this->firstId() + 99);
        $this->deleteOwn('attribute_sets', 'name LIKE %s', $this->tag() . '%');
    }
}

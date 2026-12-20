<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineAttributeSetRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineProductRepository;
use OrillaCart\Tests\Fixtures\Catalog\AttributeSetRepositoryContract;

/**
 * The attribute sets in MySQL, to the same contract as the tests' (InMemoryAttributeSetRepositoryTest). What the
 * run made goes after it: its products by their ids, its sets by their names, each with what it holds.
 */
final class DoctrineAttributeSetRepositoryTest extends AttributeSetRepositoryContract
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

    protected function sets(): AttributeSetRepository
    {
        return new DoctrineAttributeSetRepository($this->entities());
    }

    protected function products(): ProductRepository
    {
        return new DoctrineProductRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('products', 'id BETWEEN %d AND %d', $this->firstId(), $this->firstId() + 99);
        $this->deleteOwn('attribute_sets', 'name LIKE %s', $this->tag() . '%');
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Domain\MakerRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineMakerRepository;
use OrillaCart\Tests\Fixtures\Catalog\MakerRepositoryContract;

/** The makers in MySQL, to the same contract as the tests' (InMemoryMakerRepositoryTest). */
final class DoctrineMakerRepositoryTest extends MakerRepositoryContract
{
    use ContractInMySql;

    private ?DoctrineMakerRepository $makers = null;

    /** One for the test, as the shop's container keeps one: those it read are kept for the request. */
    protected function makers(): MakerRepository
    {
        return $this->makers ??= new DoctrineMakerRepository($this->entities());
    }

    private function clean(): void
    {
        // First those that name another, which MySQL keeps while they do.
        $this->deleteOwn('product_makers', 'responsible_id IS NOT NULL AND name LIKE %s', 'Contract 1531 %');
        $this->deleteOwn('product_makers', 'name LIKE %s', 'Contract 1531 %');
    }
}

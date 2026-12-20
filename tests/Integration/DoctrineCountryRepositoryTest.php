<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Geography\Domain\CountryRepository;
use OrillaCart\Geography\Infrastructure\Doctrine\DoctrineCountryRepository;
use OrillaCart\Tests\Fixtures\Geography\CountryRepositoryContract;

/** The countries in the shop's table, to the same contract as the tests' (InMemoryCountryRepositoryTest). */
final class DoctrineCountryRepositoryTest extends CountryRepositoryContract
{
    use ContractInMySql;

    protected function countries(): CountryRepository
    {
        return new DoctrineCountryRepository($this->entities());
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Geography;

use OrillaCart\Geography\Domain\CountryRepository;
use OrillaCart\Tests\Fixtures\Geography\CountryRepositoryContract;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;

/** The tests' countries, to the same contract as the shop's table (DoctrineCountryRepositoryTest). */
final class InMemoryCountryRepositoryTest extends CountryRepositoryContract
{
    protected function countries(): CountryRepository
    {
        return new InMemoryCountryRepository();
    }
}

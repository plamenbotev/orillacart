<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Domain\ImportRegistrationsRepository;
use OrillaCart\Tests\Fixtures\Tax\ImportRegistrationsRepositoryContract;
use OrillaCart\Tests\Fixtures\Tax\InMemoryImportRegistrations;

/** The tests' import schemes the shop sells under, to the same contract as the site's (OptionImportRegistrationsRepositoryTest). */
final class InMemoryImportRegistrationsTest extends ImportRegistrationsRepositoryContract
{
    protected function registrations(): ImportRegistrationsRepository
    {
        return new InMemoryImportRegistrations();
    }
}

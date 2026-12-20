<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Domain\ImportRegistrationsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionImportRegistrationsRepository;
use OrillaCart\Tests\Fixtures\Tax\ImportRegistrationsRepositoryContract;
use Psr\Log\NullLogger;

/** The import schemes the shop sells under as the site keeps them, to the same contract as the tests' (InMemoryImportRegistrationsTest). */
final class OptionImportRegistrationsRepositoryTest extends ImportRegistrationsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionImportRegistrationsRepository::OPTION, null);
        delete_option(OptionImportRegistrationsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionImportRegistrationsRepository::OPTION) : update_option(OptionImportRegistrationsRepository::OPTION, $this->before, true);
    }

    protected function registrations(): ImportRegistrationsRepository
    {
        return new OptionImportRegistrationsRepository(new NullLogger());
    }
}

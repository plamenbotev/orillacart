<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Domain\TaxSettingsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionTaxSettingsRepository;
use OrillaCart\Tests\Fixtures\Tax\TaxSettingsRepositoryContract;
use Psr\Log\NullLogger;

/** The tax settings as the site keeps them, to the same contract as the tests' (InMemoryTaxSettingsRepositoryTest). */
final class OptionTaxSettingsRepositoryTest extends TaxSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionTaxSettingsRepository::OPTION, null);
        delete_option(OptionTaxSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionTaxSettingsRepository::OPTION) : update_option(OptionTaxSettingsRepository::OPTION, $this->before, true);
    }

    protected function settings(): TaxSettingsRepository
    {
        return new OptionTaxSettingsRepository(new NullLogger());
    }
}

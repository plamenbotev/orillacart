<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Domain\TaxSettingsRepository;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxSettingsRepository;
use OrillaCart\Tests\Fixtures\Tax\TaxSettingsRepositoryContract;

/** The tests' tax settings, to the same contract as the site's (OptionTaxSettingsRepositoryTest). */
final class InMemoryTaxSettingsRepositoryTest extends TaxSettingsRepositoryContract
{
    protected function settings(): TaxSettingsRepository
    {
        return new InMemoryTaxSettingsRepository();
    }
}

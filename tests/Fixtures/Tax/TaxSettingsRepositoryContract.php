<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tax\Domain\TaxSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the tax settings does, the site's and the tests' alike (PLAN 1160): the defaults until
 * saved, then every choice as it was saved, each save replacing the one before.
 */
abstract class TaxSettingsRepositoryContract extends TestCase
{
    abstract protected function settings(): TaxSettingsRepository;

    public function testTheDefaultsUntilSaved(): void
    {
        self::assertEquals(TaxSettings::defaults(), $this->settings()->load());
    }

    public function testEveryChoiceIsKeptAsSaved(): void
    {
        $settings = $this->settings();
        $chosen = new TaxSettings(TaxBasis::EuDestination, 7, true, true, true, ['US-TX', 'US-AZ'], 'a_service', TaxSettings::REFUSE, true, TaxSettings::WITH_TAX, TaxSettings::WITHOUT_TAX, 'incl. VAT', false, true, '8500.50');
        $settings->save($chosen);

        self::assertEquals($chosen, $settings->load(), 'every choice, none at its default');

        $settings->save(TaxSettings::defaults());
        self::assertEquals(TaxSettings::defaults(), $settings->load(), 'the later save replaces the earlier');
    }
}

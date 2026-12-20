<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\CurrencyPosition;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\FreeItemsOnReturn;
use OrillaCart\Settings\Domain\GuestsAtUnpaidLimit;
use OrillaCart\Settings\Domain\ReportDay;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's settings does, the site's and the tests' alike (PLAN 1160): the defaults until
 * saved, then every choice as it was saved, a choice of "never" or "no limit" kept as that and not taken for the
 * default, each save replacing the one before.
 */
abstract class SettingsRepositoryContract extends TestCase
{
    abstract protected function settings(): SettingsRepository;

    public function testTheDefaultsUntilSaved(): void
    {
        self::assertEquals(StoreSettings::defaults(), $this->settings()->load());
    }

    public function testEveryChoiceIsKeptAsSaved(): void
    {
        $settings = $this->settings();
        $chosen = new StoreSettings(new Currency('KWD'), 2, WeightUnit::Gram, DimensionUnit::Inch, 'US', 'CA', '90210', 'KD', CurrencyPosition::BeforeWithSpace, true, true, ['US', 'CA'], true, true, 5, 14, 30, Money::of('12.50'), ReportDay::Placed, FreeItemsOnReturn::ComeBack, 730, 10, GuestsAtUnpaidLimit::Refuse);
        $settings->save($chosen);

        self::assertEquals($chosen, $settings->load(), 'every choice, none at its default');

        $settings->save(StoreSettings::defaults());
        self::assertEquals(StoreSettings::defaults(), $settings->load(), 'the later save replaces the earlier');
    }

    public function testNeverAndNoLimitAreKeptAndNotTakenForTheDefaults(): void
    {
        $settings = $this->settings();
        $chosen = new StoreSettings(new Currency('EUR'), null, WeightUnit::Kilogram, DimensionUnit::Centimetre, unpaidHoldDays: null, unpaidOrdersEach: null);
        $settings->save($chosen);

        $loaded = $settings->load();
        self::assertNull($loaded->unpaidHoldDays, 'unpaid orders never cancelled');
        self::assertNull($loaded->unpaidOrdersEach, 'any number of unpaid orders');
        self::assertEquals($chosen, $loaded);
    }
}

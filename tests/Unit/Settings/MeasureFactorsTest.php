<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Application\Dto\MeasureFactors;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use PHPUnit\Framework\TestCase;

/** The factors a change of the shop's units multiplies every measure by, worked out once (PLAN 1212). */
final class MeasureFactorsTest extends TestCase
{
    public function testAChangeOfUnitsGivesTheFactorsAndNoChangeNone(): void
    {
        $kilograms = new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG');
        $grams = new StoreSettings(new Currency('EUR'), 2, WeightUnit::Gram, DimensionUnit::Millimetre, 'BG');

        $factors = MeasureFactors::of(new SettingsChanged($kilograms, $grams));
        self::assertNotNull($factors);
        self::assertEqualsWithDelta(1000.0, $factors->weight, 1e-9);
        self::assertEqualsWithDelta(10.0, $factors->length, 1e-9);
        self::assertNull(MeasureFactors::of(new SettingsChanged($kilograms, $kilograms)));
    }
}

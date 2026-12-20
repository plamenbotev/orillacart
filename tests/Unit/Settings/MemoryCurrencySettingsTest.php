<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Domain\CurrencySettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\CurrencySettingsRepositoryContract;
use OrillaCart\Tests\Fixtures\Settings\MemoryCurrencySettings;

/** The tests' currencies offered, to the same contract as the site's (OptionCurrencySettingsRepositoryTest). */
final class MemoryCurrencySettingsTest extends CurrencySettingsRepositoryContract
{
    protected function currencies(): CurrencySettingsRepository
    {
        return new MemoryCurrencySettings();
    }
}

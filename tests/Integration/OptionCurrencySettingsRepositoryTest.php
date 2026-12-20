<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Settings\Domain\CurrencySettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionCurrencySettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\CurrencySettingsRepositoryContract;

/** The currencies offered as the site keeps them, to the same contract as the tests' (MemoryCurrencySettingsTest). */
final class OptionCurrencySettingsRepositoryTest extends CurrencySettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionCurrencySettingsRepository::OPTION, null);
        delete_option(OptionCurrencySettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionCurrencySettingsRepository::OPTION) : update_option(OptionCurrencySettingsRepository::OPTION, $this->before, true);
    }

    protected function currencies(): CurrencySettingsRepository
    {
        return new OptionCurrencySettingsRepository();
    }
}

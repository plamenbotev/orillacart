<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\CurrencySettings;
use OrillaCart\Settings\Domain\CurrencySettingsRepository;
use OrillaCart\Tests\Fixtures\RolledBackWithTransactions;

final class MemoryCurrencySettings implements CurrencySettingsRepository
{
    use RolledBackWithTransactions;

    public CurrencySettings $settings;

    public function __construct()
    {
        $this->settings = new CurrencySettings();
    }

    public function load(): CurrencySettings
    {
        return $this->settings;
    }

    public function save(CurrencySettings $settings): void
    {
        $this->settings = $settings;
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Platform\I18n\ShopMoneyText;
use OrillaCart\Platform\WordPress\Extensions\AddOnShop;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\CurrencySettings;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Shared\Security\ReadOnlyRequest;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\RecordingDispatcher;
use OrillaCart\Tests\Fixtures\Settings\ChosenCurrency;
use OrillaCart\Tests\Fixtures\Settings\InMemorySettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\MemoryCurrencySettings;

/** The shop's facts as add-ons are given them (Registry::shop()), from settings in memory. */
final class ShopInMemory
{
    public static function with(
        ?StoreSettings $settings = null,
        CurrencySettings $offered = new CurrencySettings(),
        ChosenCurrency $chosen = new ChosenCurrency(),
        FakeContentLanguages $content = new FakeContentLanguages([]),
        FakeLanguages $languages = new FakeLanguages(),
        bool $readOnly = false,
        bool $byKey = false,
    ): AddOnShop {
        $shop = new SettingsService(new InMemorySettingsRepository($settings), new RecordingDispatcher(), new GeographyService(new InMemoryCountryRepository()), new ImmediateTransactions(), new FakeAuthorization());

        $currencies = new MemoryCurrencySettings();
        $currencies->settings = $offered;

        return new AddOnShop($shop, new Currencies($currencies, $shop, $chosen), $content, $languages, new ShopMoneyText($shop), new readonly class ($readOnly, $byKey) implements ReadOnlyRequest {
            public function __construct(private bool $readOnly, private bool $byKey) {}

            public function readOnly(): bool
            {
                return $this->readOnly;
            }

            public function byKey(): bool
            {
                return $this->byKey;
            }
        });
    }
}

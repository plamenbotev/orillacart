<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application\Dto;

use OrillaCart\Settings\Domain\CurrencyPosition;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Security\Shows;

/**
 * The shop settings as admin screens and the REST API show them, with the choices each field allows.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class SettingsView
{
    /**
     * @param list<string> $weightUnits
     * @param list<string> $dimensionUnits
     * @param list<string>|null $sellTo       countries the shop sells to; null for everywhere, as an update says it
     * @param list<string> $currencyPositions
     */
    public function __construct(
        public string $currency,
        /** The decimals amounts are priced, charged and shown in. */
        public int $priceDecimals,
        public string $weightUnit,
        public string $dimensionUnit,
        public ?string $shopCountry,
        public ?string $shopState,
        public array $weightUnits,
        public array $dimensionUnits,
        public ?string $shopPostcode = null,
        public string $currencySign = '',
        public string $currencyPosition = 'after_space',
        public bool $catalogOnly = false,
        public bool $hidePrices = false,
        public ?array $sellTo = null,
        public array $currencyPositions = [],
        public bool $showLowestPrice = false,
        /** The shop's choice of fewer decimals than the currency has; null for the currency's own. */
        public ?int $fewerDecimals = null,
        /** The currency's own decimals (ISO 4217), the most amounts can have. */
        public int $currencyDecimals = 2,
        /** Deleting the plugin removes the shop's data too. */
        public bool $removeDataOnUninstall = false,
        public int $lowStockThreshold = StoreSettings::DEFAULT_LOW_STOCK_THRESHOLD,
        public ?int $unpaidHoldDays = StoreSettings::DEFAULT_UNPAID_HOLD_DAYS,
        public ?int $returnDays = null,
        public ?string $minimumOrder = null,
        /** The day the reports count an order on: paid or placed. */
        public string $reportDay = 'paid',
        /** What a deal that gave free items refunds when some of its items go back. */
        public string $freeItemsOnReturn = 'spread',
        /** How many days the shop keeps its history: stock movements, past prices, carts left at checkout. */
        public int $historyDays = StoreSettings::DEFAULT_HISTORY_DAYS,
        /** Orders on hold unpaid one shopper may have at once; null for no limit. */
        public ?int $unpaidOrdersEach = StoreSettings::DEFAULT_UNPAID_ORDERS_EACH,
        /** What a guest is told once the place they order from holds that many: "confirm_email" or "refuse". */
        public string $guestsAtUnpaidLimit = 'confirm_email',
        /** A product sent to customers is not published until it names its maker, and who answers for it in the EU (design 96). */
        public bool $refuseWithoutMaker = false,
        /** The country the goods leave from, where that is not the shop's own; null for the shop's (PLAN 1538). */
        public ?string $goodsFrom = null,
    ) {}

    /**
     * The decimals amounts in a currency are priced, charged, split and refunded in: the shop's choice for its own
     * (whole forints, as PayPal takes them), ISO 4217's for any other. The one owner of a shop's money decimals: a
     * share of a line, a gift card or a refund's tax rounded to ISO's beside it is 966.67 Ft in a shop of whole
     * forints (PLAN 1131). Not ISO's minor units of a payment API: those are MinorUnits'.
     */
    public function decimalsOf(string $currency): int
    {
        return $currency === $this->currency ? $this->priceDecimals : new Currency($currency)->decimals();
    }

    public static function fromSettings(StoreSettings $settings): self
    {
        return new self(
            $settings->currency->code,
            $settings->priceDecimals,
            $settings->weightUnit->value,
            $settings->dimensionUnit->value,
            $settings->shopCountry,
            $settings->shopState,
            WeightUnit::values(),
            DimensionUnit::values(),
            $settings->shopPostcode,
            $settings->currencySign,
            $settings->currencyPosition->value,
            $settings->catalogOnly,
            $settings->hidePrices,
            $settings->sellTo === [] ? null : $settings->sellTo,
            CurrencyPosition::values(),
            $settings->showLowestPrice,
            $settings->fewerDecimals,
            $settings->currency->decimals(),
            $settings->removeDataOnUninstall,
            $settings->lowStockThreshold,
            $settings->unpaidHoldDays,
            $settings->returnDays,
            $settings->minimumOrder === null ? null : (string) $settings->minimumOrder,
            $settings->reportDay->value,
            $settings->freeItemsOnReturn->value,
            $settings->historyDays,
            $settings->unpaidOrdersEach,
            $settings->guestsAtUnpaidLimit->value,
            $settings->refuseWithoutMaker,
            $settings->goodsFrom,
        );
    }

    /** Whether the shop sells to a country: every country when it names none. */
    public function sellsTo(string $country): bool
    {
        return $this->sellTo === null || \in_array($country, $this->sellTo, true);
    }
}

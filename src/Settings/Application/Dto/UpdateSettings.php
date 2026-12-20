<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application\Dto;

use OrillaCart\Settings\Domain\CurrencyPosition;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\FreeItemsOnReturn;
use OrillaCart\Settings\Domain\GuestsAtUnpaidLimit;
use OrillaCart\Settings\Domain\ReportDay;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Command: replace the shop settings. Every field is required, so a request states the whole configuration;
 * the shop address fields take null for "not set".
 */
final readonly class UpdateSettings
{
    /**
     * @param list<string>|null $sellTo countries the shop sells to, at least one; left out (null) for everywhere, never
     *                                an empty list (PLAN 1141)
     */
    public function __construct(
        #[Assert\Regex('/^[A-Z]{3}$/D', message: 'Use a three-letter currency code such as EUR.')]
        public string $currency,
        /** Fewer decimals than the currency has; null for the currency's own. */
        #[Assert\PositiveOrZero]
        public ?int $fewerDecimals,
        #[Assert\Choice(callback: [WeightUnit::class, 'values'])]
        public string $weightUnit,
        #[Assert\Choice(callback: [DimensionUnit::class, 'values'])]
        public string $dimensionUnit,
        #[Assert\Regex('/^[A-Z]{2}$/', message: 'Use a two-letter country code such as DE.')]
        public ?string $shopCountry,
        #[Assert\Regex('/^[A-Z0-9]{1,3}$/', message: 'Use the state code, such as CA.')]
        public ?string $shopState,
        #[Assert\Length(min: 1, max: 20)]
        public ?string $shopPostcode = null,
        #[Assert\Length(max: StoreSettings::MAX_SIGN_LENGTH)]
        public string $currencySign = '',
        #[Assert\Choice(callback: [CurrencyPosition::class, 'values'])]
        public string $currencyPosition = 'after_space',
        public bool $catalogOnly = false,
        public bool $hidePrices = false,
        #[Assert\All([new Assert\Regex('/^[A-Z]{2}$/', message: 'Use two-letter country codes such as DE.')])]
        #[Assert\Count(min: 1, minMessage: 'Name at least one country, or leave the field out to sell everywhere.')]
        public ?array $sellTo = null,
        public bool $showLowestPrice = false,
        public bool $removeDataOnUninstall = false,
        #[Assert\PositiveOrZero]
        public int $lowStockThreshold = StoreSettings::DEFAULT_LOW_STOCK_THRESHOLD,
        #[Assert\Range(min: 1, max: 365)]
        public ?int $unpaidHoldDays = StoreSettings::DEFAULT_UNPAID_HOLD_DAYS,
        #[Assert\Range(min: 1, max: 365)]
        public ?int $returnDays = null,
        /** The least the items may come to, after discounts; null or empty for no least. */
        #[Assert\Regex('/^(\d{1,11}(\.\d{1,4})?)?$/', message: 'Use an amount with up to four decimals, such as 19.90.')]
        public ?string $minimumOrder = null,
        /** The day the reports count an order on: paid or placed. */
        #[Assert\Choice(callback: [ReportDay::class, 'values'])]
        public string $reportDay = 'paid',
        /**
         * A deal that gave free items, when some of its items go back: "spread" (each refunds its share of the deal),
         * or once what is kept no longer earns a free item "charged" (its price kept from the refund), "come_back"
         * or "stay_free".
         */
        #[Assert\Choice(callback: [FreeItemsOnReturn::class, 'values'])]
        public string $freeItemsOnReturn = 'spread',
        /** How many days the shop keeps its history: stock movements, past prices, carts left at checkout. */
        #[Assert\Range(min: StoreSettings::LEAST_HISTORY_DAYS, max: StoreSettings::MOST_HISTORY_DAYS)]
        public int $historyDays = StoreSettings::DEFAULT_HISTORY_DAYS,
        /** Orders on hold unpaid one shopper may have at once; null for no limit. */
        #[Assert\Range(min: 1, max: StoreSettings::MOST_UNPAID_ORDERS_EACH)]
        public ?int $unpaidOrdersEach = StoreSettings::DEFAULT_UNPAID_ORDERS_EACH,
        /**
         * A guest ordering from a place that holds that many: "confirm_email" (a link sent to their email, after
         * which their orders are counted by that mailbox), or "refuse".
         */
        #[Assert\Choice(callback: [GuestsAtUnpaidLimit::class, 'values'])]
        public string $guestsAtUnpaidLimit = 'confirm_email',
    ) {}
}

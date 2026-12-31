<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Domain;

use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;

/**
 * How the shop prices and measures things, and where it is. Always complete and valid: a shop that never
 * saved its settings runs on the defaults.
 */
final readonly class StoreSettings
{
    public const int MAX_SIGN_LENGTH = 8;
    public const int DEFAULT_LOW_STOCK_THRESHOLD = 2;
    /** A week: an order on hold for a bank transfer holds its stock no longer, unless the shop says otherwise. */
    public const int DEFAULT_UNPAID_HOLD_DAYS = 7;
    /** Orders on hold unpaid one shopper may have at once, by default. */
    public const int DEFAULT_UNPAID_ORDERS_EACH = 3;
    public const int MOST_UNPAID_ORDERS_EACH = 100;
    /** A year of history by default; never less than the 30 days the EU's Omnibus directive looks back, with room. */
    public const int DEFAULT_HISTORY_DAYS = 365;
    public const int LEAST_HISTORY_DAYS = 90;
    public const int MOST_HISTORY_DAYS = 3650;

    /** The decimals amounts are priced, charged and shown in: the currency's, or fewer when the shop chose so. */
    public int $priceDecimals;

    /** Fewer decimals than the currency has, as the shop chose (whole forints for PayPal); null for the currency's. */
    public ?int $fewerDecimals;

    /**
     * @param int|null     $decimals     fewer decimals than the currency has; null, or the currency's own, to follow it
     * @param string       $currencySign shown with amounts; empty to show the currency code
     * @param bool         $catalogOnly  products are shown but not sold
     * @param bool         $hidePrices   prices are not shown, and products are not sold online, unless a product says otherwise
     * @param list<string> $sellTo       countries (ISO 3166-1 alpha-2) the shop sells to; empty for everywhere
     */
    public function __construct(
        public Currency $currency,
        ?int $decimals,
        public WeightUnit $weightUnit,
        public DimensionUnit $dimensionUnit,
        /** ISO 3166-1 alpha-2 code of the country the shop sells from; null until the shop sets it. */
        public ?string $shopCountry = null,
        /** ISO 3166-2 subdivision code without the country prefix; only with a country that has states. */
        public ?string $shopState = null,
        public ?string $shopPostcode = null,
        public string $currencySign = '',
        public CurrencyPosition $currencyPosition = CurrencyPosition::AfterWithSpace,
        public bool $catalogOnly = false,
        public bool $hidePrices = false,
        public array $sellTo = [],
        /** Sales show the lowest price of the 30 days before them, as the EU's Omnibus directive asks. */
        public bool $showLowestPrice = false,
        /** Deleting the plugin removes the shop's data too: orders, products, settings and files. */
        public bool $removeDataOnUninstall = false,
        /** The shop hears when a stockroom holds this many of an item or fewer, unless the stockroom or item says otherwise. */
        public int $lowStockThreshold = self::DEFAULT_LOW_STOCK_THRESHOLD,
        /** Orders on hold for a payment made outside the shop are cancelled after this many days unpaid; null never. */
        public ?int $unpaidHoldDays = self::DEFAULT_UNPAID_HOLD_DAYS,
        /** Customers may ask to return items this many days after their order shipped; null takes no returns. */
        public ?int $returnDays = null,
        /** The least the items may come to, after discounts, for the customer to order; null for no least. */
        public ?Money $minimumOrder = null,
        /** The day the reports count an order on: paid, or placed. Changing it counts every order again. */
        public ReportDay $reportDay = ReportDay::Paid,
        /** What a deal that gave free items refunds when some of its items go back. */
        public FreeItemsOnReturn $freeItemsOnReturn = FreeItemsOnReturn::Spread,
        /** How many days the shop keeps its history: stock movements, past prices and the record of carts left at checkout. */
        public int $historyDays = self::DEFAULT_HISTORY_DAYS,
        /**
         * Orders on hold unpaid (a bank transfer, cash on delivery) one shopper, by account or for a guest by where
         * they order from, may have at once: each holds its stock until paid; null for no limit.
         */
        public ?int $unpaidOrdersEach = self::DEFAULT_UNPAID_ORDERS_EACH,
        /** What a guest is told once the place they order from holds that many: confirm your email, or no. */
        public GuestsAtUnpaidLimit $guestsAtUnpaidLimit = GuestsAtUnpaidLimit::ConfirmEmail,
        /** A product sent to customers is not published until it names its maker, and who answers for it in the EU (design 96). */
        public bool $refuseWithoutMaker = false,
        /** The country the goods leave from, where that is not the shop's own; null for the shop's (PLAN 1538). */
        public ?string $goodsFrom = null,
    ) {
        if ($minimumOrder !== null && ($minimumOrder->isNegative() || $minimumOrder->isZero())) {
            throw new RuleViolation('A minimum order is more than nothing; leave it empty for none.', 'orillacart_invalid_minimum_order');
        }
        if ($unpaidHoldDays !== null && ($unpaidHoldDays < 1 || $unpaidHoldDays > 365)) {
            throw new RuleViolation('Unpaid orders are cancelled after 1 to 365 days, or never.', 'orillacart_invalid_unpaid_days');
        }
        if ($returnDays !== null && ($returnDays < 1 || $returnDays > 365)) {
            throw new RuleViolation('Customers return items within 1 to 365 days, or the shop takes no returns.', 'orillacart_invalid_return_days');
        }
        if ($lowStockThreshold < 0) {
            throw new RuleViolation('A low stock threshold is 0 or more.', 'orillacart_invalid_low_stock_threshold');
        }
        if ($unpaidOrdersEach !== null && ($unpaidOrdersEach < 1 || $unpaidOrdersEach > self::MOST_UNPAID_ORDERS_EACH)) {
            throw new RuleViolation('A shopper may have 1 to %d unpaid orders at once, or any number.', 'orillacart_invalid_unpaid_orders', values: [self::MOST_UNPAID_ORDERS_EACH]);
        }
        if ($historyDays < self::LEAST_HISTORY_DAYS || $historyDays > self::MOST_HISTORY_DAYS) {
            throw new RuleViolation('The history is kept for %1$d to %2$d days.', 'orillacart_invalid_history_days', values: [self::LEAST_HISTORY_DAYS, self::MOST_HISTORY_DAYS]);
        }
        $most = $currency->decimals();
        if ($decimals !== null && ($decimals < 0 || $decimals > $most)) {
            throw new RuleViolation(
                'Amounts in %1$s have at most %2$d decimals.',
                'orillacart_invalid_price_decimals',
                values: [$currency->code, $most],
            );
        }
        $this->fewerDecimals = $decimals === $most ? null : $decimals;
        $this->priceDecimals = $decimals ?? $most;
        if ($shopState !== null && $shopCountry === null) {
            throw new RuleViolation('The shop state needs a shop country.', 'orillacart_invalid_shop_address');
        }
        if ($shopPostcode !== null && (trim($shopPostcode) === '' || mb_strlen($shopPostcode) > 20)) {
            throw new RuleViolation('A postcode has 1 to 20 characters.', 'orillacart_invalid_shop_address');
        }
        if (mb_strlen($currencySign) > self::MAX_SIGN_LENGTH || trim($currencySign) !== $currencySign) {
            throw new RuleViolation('A currency sign has up to %d characters, without spaces at either end.', 'orillacart_invalid_currency_sign', values: [self::MAX_SIGN_LENGTH]);
        }
        foreach ($sellTo as $country) {
            if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
                throw new RuleViolation('"%s" is not a country code.', 'orillacart_invalid_country', values: [$country]);
            }
        }
        if (\count($sellTo) !== \count(array_unique($sellTo))) {
            throw new RuleViolation('A country is listed twice.', 'orillacart_invalid_country');
        }
    }

    /** Whether the shop sells to addresses in the country. */
    public function sellsTo(string $country): bool
    {
        return $this->sellTo === [] || \in_array($country, $this->sellTo, true);
    }

    public static function defaults(): self
    {
        return new self(new Currency('EUR'), null, WeightUnit::Kilogram, DimensionUnit::Centimetre);
    }

    public function equals(self $other): bool
    {
        return $this->values() === $other->values();
    }

    /**
     * Every setting by its name, as plain values: what the shop keeps, and what add-ons hear of a change.
     *
     * @return array{currency: string, fewer_decimals: ?int, weight_unit: string, dimension_unit: string, shop_country: ?string, shop_state: ?string, shop_postcode: ?string, currency_sign: string, currency_position: string, catalog_only: bool, hide_prices: bool, sell_to: list<string>, show_lowest_price: bool, remove_data_on_uninstall: bool, low_stock_threshold: int, unpaid_hold_days: ?int, return_days: ?int, minimum_order: ?string, report_day: string, free_items_on_return: string, history_days: int, unpaid_orders_each: ?int, guests_at_unpaid_limit: string, refuse_without_maker: bool, goods_from: ?string}
     */
    public function values(): array
    {
        return [
            'currency' => $this->currency->code,
            'fewer_decimals' => $this->fewerDecimals,
            'weight_unit' => $this->weightUnit->value,
            'dimension_unit' => $this->dimensionUnit->value,
            'shop_country' => $this->shopCountry,
            'shop_state' => $this->shopState,
            'shop_postcode' => $this->shopPostcode,
            'currency_sign' => $this->currencySign,
            'currency_position' => $this->currencyPosition->value,
            'catalog_only' => $this->catalogOnly,
            'hide_prices' => $this->hidePrices,
            'sell_to' => $this->sellTo,
            'show_lowest_price' => $this->showLowestPrice,
            'remove_data_on_uninstall' => $this->removeDataOnUninstall,
            'low_stock_threshold' => $this->lowStockThreshold,
            'unpaid_hold_days' => $this->unpaidHoldDays,
            'return_days' => $this->returnDays,
            'minimum_order' => $this->minimumOrder === null ? null : (string) $this->minimumOrder,
            'report_day' => $this->reportDay->value,
            'free_items_on_return' => $this->freeItemsOnReturn->value,
            'history_days' => $this->historyDays,
            'unpaid_orders_each' => $this->unpaidOrdersEach,
            'guests_at_unpaid_limit' => $this->guestsAtUnpaidLimit->value,
            'refuse_without_maker' => $this->refuseWithoutMaker,
            'goods_from' => $this->goodsFrom,
        ];
    }
}

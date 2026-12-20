<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;

/**
 * The shop's least order: what checkout shows and placing an order refuses below it.
 */
final readonly class MinimumOrder
{
    public function __construct(
        private SettingsService $settings,
        private Currencies $currencies,
    ) {}

    /**
     * The shop's least order and how much more the items need, when they come to less after discounts.
     *
     * @param Money $items what the items come to after discounts, gift cards left out (OrderPricing's sized)
     *
     * @return array{minimumOrder: ?string, minimumShort: ?string}
     */
    public function of(Money $items, string $currency): array
    {
        $least = $this->settings->current()->minimumOrder;
        $minimum = $least === null ? null : $this->currencies->amount(Money::of($least), $currency);
        if ($minimum === null || $items->compare($minimum) >= 0) {
            return ['minimumOrder' => null, 'minimumShort' => null];
        }

        return ['minimumOrder' => (string) $minimum, 'minimumShort' => (string) $minimum->subtract($items)];
    }

    /**
     * @param Money $items what the items come to after discounts, gift cards left out (OrderPricing's sized)
     *
     * @throws CheckoutRuleViolation for an order below the shop's least order
     */
    public function required(Money $items, string $currency): void
    {
        ['minimumOrder' => $minimum] = $this->of($items, $currency);
        if ($minimum !== null) {
            throw new CheckoutRuleViolation('Orders start at %1$s %2$s. Add more items to order.', 'orillacart_below_minimum_order', values: [Money::of($minimum)->format($this->currencies->decimals($currency)), $currency]);
        }
    }
}

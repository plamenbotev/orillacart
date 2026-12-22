<?php

declare(strict_types=1);

namespace OrillaCart\Platform\I18n;

use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\CurrencyPosition;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\View\MoneyText;

/**
 * Prices as the shop writes them: the shop's decimals and sign in its own currency, another currency's decimals and
 * code in that one, exact to the last decimal (never through a float), with WordPress's locale choosing the
 * separators.
 */
final readonly class ShopMoneyText implements MoneyText
{
    public function __construct(private SettingsService $settings) {}

    public function text(Money $amount, ?string $currency = null): string
    {
        $settings = $this->settings->current();
        $own = $currency === null || $currency === $settings->currency;
        $fixed = $amount->format($own ? $settings->priceDecimals : new Currency($currency)->decimals());
        [$whole, $fraction] = explode('.', $fixed . '.');
        $negative = str_starts_with($whole, '-');
        $whole = ltrim($whole, '-');
        $locale = $GLOBALS['wp_locale'] ?? null;
        $format = $locale instanceof \WP_Locale ? $locale->number_format : [];
        $thousands = \is_string($format['thousands_sep'] ?? null) ? $format['thousands_sep'] : ',';
        $point = \is_string($format['decimal_point'] ?? null) ? $format['decimal_point'] : '.';
        $number = ($negative ? '-' : '') . strrev(implode(strrev($thousands), str_split(strrev($whole), 3))) . ($fraction === '' ? '' : $point . $fraction);
        $sign = !$own ? $currency : ($settings->currencySign !== '' ? $settings->currencySign : $settings->currency);

        return CurrencyPosition::from($settings->currencyPosition)->place($number, $sign);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Application;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Tax\Domain\CustomsBorder;
use OrillaCart\Tax\Domain\NorthernIreland;

/**
 * Where the shop's goods leave from: the country its settings name, or else its own (PLAN 1538). One for the whole
 * shop, all its stockrooms being there. Where the shop itself is established is another matter: its settings say it.
 */
final readonly class GoodsOrigin
{
    public function __construct(
        private SettingsService $settings,
        private GeographyService $geography,
    ) {}

    /** Null for a shop that has not said where it is. */
    public function country(): ?string
    {
        $shop = $this->settings->current();

        return $this->geography->locate($shop->goodsFrom ?? $shop->shopCountry, null)?->country;
    }

    /** Whether they leave from inside the EU. */
    public function inEu(): bool
    {
        $shop = $this->settings->current();
        $country = $this->country();

        // The postcode is the shop's: it says nothing of a place in another country.
        return $this->euForGoods($country, $country === $shop->shopCountry ? $shop->shopPostcode : null);
    }

    /** Whether a place is in the EU for goods, which takes in Northern Ireland. */
    public function euForGoods(?string $country, ?string $postcode): bool
    {
        return $this->geography->locate($country, null)?->inEu === true || NorthernIreland::covers($country, $postcode);
    }

    /** Whether they cross a customs border to a place: unknown without a country on either side, and then taken for no. */
    public function crossesTo(?string $country, ?string $postcode): bool
    {
        $from = $this->country();
        $to = $this->geography->locate($country, null)?->country;

        return $from !== null && $to !== null && CustomsBorder::between($from, $this->inEu(), $to, $this->euForGoods($to, $postcode));
    }

    /** The country they leave from, where a customs border lies between it and the shop: then no sale is an export of the shop's. */
    public function acrossTheBorder(): ?string
    {
        $shop = $this->settings->current();

        return $this->crossesTo($shop->shopCountry, $shop->shopPostcode) ? $this->country() : null;
    }
}

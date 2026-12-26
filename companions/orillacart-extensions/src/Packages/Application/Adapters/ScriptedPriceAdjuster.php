<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Pricing\PriceAdjuster;
use OrillaCart\Extension\Pricing\PriceQuery;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `price_adjuster "id" { fn adjust(query) }`: answers the price to charge, or null to leave it. */
final class ScriptedPriceAdjuster extends ScriptedProvider implements PriceAdjuster
{
    public function adjust(PriceQuery $query): ?string
    {
        try {
            // A price in another currency than the one asked about is no price of this one: the price stays.
            return $this->call('adjust', [Values::priceQuery($query)], static fn(mixed $price): ?string => $price instanceof Money && $query->currency !== '' && Ops::currencyOf($price) !== null && Ops::currencyOf($price) !== strtoupper($query->currency)
                ? null
                : Values::amount($price));
        } catch (HandlerFailed) {
            return null;
        }
    }
}

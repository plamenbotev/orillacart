<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Adapters;

use OrillaCart\Extension\Pricing\PriceAdjuster;
use OrillaCart\Extension\Pricing\PriceQuery;
use OrillaCart\Packages\Application\Values;
use OrillaCart\Packages\Domain\HandlerFailed;
use OrillaCart\Scripting\Domain\Money;
use OrillaCart\Scripting\Domain\Ops;

/** `price_adjuster "id" { fn adjust(query) }`: answers the price to charge, or null to leave it. */
final class ScriptedPriceAdjuster extends ScriptedProvider implements PriceAdjuster
{
    public function adjust(PriceQuery $query): ?string
    {
        try {
            $price = $this->call('adjust', [Values::priceQuery($query)]);
            // A price in another currency than the one asked about is no price of this one: the price stays.
            if ($price instanceof Money && $query->currency !== '' && Ops::currencyOf($price) !== null && Ops::currencyOf($price) !== strtoupper($query->currency)) {
                return null;
            }

            return Values::amount($price);
        } catch (HandlerFailed) {
            return null;
        }
    }
}

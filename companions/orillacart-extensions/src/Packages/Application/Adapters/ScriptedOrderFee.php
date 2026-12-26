<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Checkout\Fee;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Extension\Checkout\OrderFee;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;

/** `order_fee "id" { fn fee(query) }`: answers fee.of(), or null for no fee. */
final class ScriptedOrderFee extends ScriptedProvider implements OrderFee
{
    public function fee(FeeQuery $query): ?Fee
    {
        try {
            return $this->call('fee', [Values::feeQuery($query)], self::oneOrNone(Fee::class, 'fee'), new RunTerms(items: \count($query->items)));
        } catch (HandlerFailed) {
            return null;
        }
    }
}

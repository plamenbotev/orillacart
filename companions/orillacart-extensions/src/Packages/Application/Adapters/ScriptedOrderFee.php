<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Checkout\Fee;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Extension\Checkout\OrderFee;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;

/** `order_fee "id" { fn fee(query) }`: answers fee.of(), or null for no fee. */
final class ScriptedOrderFee extends ScriptedProvider implements OrderFee
{
    public function fee(FeeQuery $query): ?Fee
    {
        try {
            $answer = $this->call('fee', [Values::feeQuery($query)], items: \count($query->items));
        } catch (HandlerFailed) {
            return null;
        }
        if ($answer === null) {
            return null;
        }
        $fee = $this->expect($answer, Fee::class, 'fee');
        \assert($fee instanceof Fee);

        return $fee;
    }
}

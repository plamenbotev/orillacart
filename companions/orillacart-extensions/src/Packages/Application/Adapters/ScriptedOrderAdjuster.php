<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `order_adjuster "id" { fn adjust(query) }`: answers a list of price.adjustment(). */
final class ScriptedOrderAdjuster extends ScriptedProvider implements OrderAdjuster
{
    public function adjust(AdjustmentQuery $query): array
    {
        try {
            $answer = $this->call('adjust', [Values::adjustmentQuery($query)], items: \count($query->lines));
        } catch (HandlerFailed) {
            return [];
        }
        $adjustments = [];
        foreach (Ops::iterable($answer === null ? [] : $answer) as $item) {
            $adjustment = $this->expect($item, Adjustment::class, 'adjust');
            \assert($adjustment instanceof Adjustment);
            $adjustments[] = $adjustment;
        }

        return $adjustments;
    }
}

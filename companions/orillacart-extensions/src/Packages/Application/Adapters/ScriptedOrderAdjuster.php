<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;

/** `order_adjuster "id" { fn adjust(query) }`: answers a list of price.adjustment(). */
final class ScriptedOrderAdjuster extends ScriptedProvider implements OrderAdjuster
{
    public function adjust(AdjustmentQuery $query): array
    {
        try {
            return $this->call('adjust', [Values::adjustmentQuery($query)], self::each(Adjustment::class, 'adjust'), new RunTerms(items: \count($query->lines)));
        } catch (HandlerFailed) {
            return [];
        }
    }
}

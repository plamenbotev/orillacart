<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Storefront\StandsBeside;

/**
 * `beside: { "cart-totals": "after" }` of a block: where it stands by itself (StandsBeside), as the script was
 * compiled (ExtensionDeclarations refuses a name or a side there is not).
 */
trait TakesItsPlace
{
    public function beside(): array
    {
        $beside = $this->declaration['props']['beside'] ?? null;
        $places = [];
        foreach (\is_array($beside) ? $beside : [] as $name => $side) {
            if (\is_string($name) && \in_array($side, [StandsBeside::BEFORE, StandsBeside::AFTER], true)) {
                $places[$name] = $side;
            }
        }

        return $places;
    }
}

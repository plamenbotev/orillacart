<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * What refunding some items is worth, as a return of them would give back: their share of what was paid, after the
 * coupons, the free items and the charges that go with them; and the shipping when asked.
 */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class RefundWorthView
{
    /**
     * @param string                                $amount   no more than is left to refund
     * @param list<array{line: int, quantity: int}> $lines    the items with the charges that go back with them
     * @param bool                                  $shipping whether it covers the shipping
     */
    public function __construct(
        public string $amount,
        public array $lines,
        public bool $shipping,
    ) {}
}

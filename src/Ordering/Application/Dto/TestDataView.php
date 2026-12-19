<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** How many test orders and test customers there are, or were removed (design 62). */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class TestDataView
{
    /**
     * @param list<HeldTestOrder> $held test orders a removal left, each with why; empty when counting
     */
    public function __construct(
        public int $orders,
        public int $customers,
        public array $held = [],
    ) {}
}

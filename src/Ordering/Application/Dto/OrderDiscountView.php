<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A coupon an order used: its code, description and what it took off the items, or whether it made shipping free.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class OrderDiscountView
{
    public function __construct(
        public string $code,
        public string $description,
        public string $amount,
        public bool $freeShipping = false,
        /** An automatic discount: shown by its description, not its code. */
        public bool $automatic = false,
    ) {}
}

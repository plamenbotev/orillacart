<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * The fee an order pays for a way to pay: a fixed amount and a percentage of the items, less discounts, and
 * shipping, as the shop's prices are.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class PaymentFeeView
{
    public function __construct(
        public string $label,
        public string $fixed,
        public string $percent,
        /** The label in the shop's own language, where the shopper's differs (design 51). */
        public ?string $shopLabel = null,
    ) {}
}

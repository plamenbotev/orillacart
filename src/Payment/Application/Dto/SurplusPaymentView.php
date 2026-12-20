<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * A second payment that completed for an order another payment paid: money the order never asked for, which the
 * shop gives back (PLAN 1123).
 */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class SurplusPaymentView
{
    /**
     * @param string      $method        the payment method's name: "Card"
     * @param string      $left          what is left of it to give back
     * @param string|null $reference     the provider's id of the payment, to find it there
     * @param bool        $givenBackHere whether the shop can give it back through its provider now
     */
    public function __construct(
        public int $id,
        public string $method,
        public string $amount,
        public string $left,
        public string $currency,
        public ?string $reference,
        public bool $givenBackHere,
    ) {}
}

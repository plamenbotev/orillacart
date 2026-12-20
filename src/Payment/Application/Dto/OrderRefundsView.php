<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * An order's refunds, what is left to refund, and whether the gateway that took the payment can give it back.
 */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class OrderRefundsView
{
    /**
     * @param string|null      $provider the payment method's name when it refunds through its provider: "PayPal"
     * @param list<RefundView>         $refunds oldest first
     * @param list<SurplusPaymentView> $surplus the payments that completed for the order after another paid it
     */
    public function __construct(
        public string $refundable,
        public string $currency,
        public bool $paid,
        public ?string $provider,
        public array $refunds,
        public array $surplus = [],
    ) {}
}

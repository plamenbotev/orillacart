<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A payment method checkout offers: what the customer picks and reads before ordering.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class PaymentOptionView
{
    public function __construct(
        public string $gateway,
        public string $name,
        public string $instructions,
    ) {}
}

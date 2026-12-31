<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A started payment: offline when there is nowhere to send the customer, otherwise the provider's page.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class PaymentStartView
{
    public function __construct(
        public int $paymentId,
        public ?string $redirectUrl,
    ) {}

    public function isOffline(): bool
    {
        return $this->redirectUrl === null;
    }
}

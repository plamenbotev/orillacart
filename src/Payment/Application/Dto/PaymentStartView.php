<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A payment can be open at the provider even when the shop could not keep the form to get there.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class PaymentStartView
{
    public function __construct(
        public int $paymentId,
        public ?string $redirectUrl,
        public bool $formUnavailable = false,
    ) {}

    public function isOffline(): bool
    {
        return $this->redirectUrl === null && !$this->formUnavailable;
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A gift card just made, or given a new code: the code shows this once, as the shop keeps only its hash.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class IssuedGiftCardView
{
    public function __construct(
        #[\SensitiveParameter]
        public string $code,
        public GiftCardView $card,
        /** Whether the email with the code went out. */
        public bool $sent,
    ) {}
}

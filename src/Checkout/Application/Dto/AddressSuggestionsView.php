<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * What the address checks said of each address on the checkout form; null where they had nothing to say.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class AddressSuggestionsView
{
    public function __construct(
        public ?AddressSuggestionView $billing,
        public ?AddressSuggestionView $shippingAddress,
    ) {}
}

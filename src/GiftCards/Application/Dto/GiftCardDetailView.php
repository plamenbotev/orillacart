<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A gift card or store credit with every change of its balance.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class GiftCardDetailView
{
    /**
     * @param list<GiftCardEntryView> $entries newest first
     */
    public function __construct(
        public GiftCardView $card,
        public array $entries,
    ) {}
}

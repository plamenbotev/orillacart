<?php

declare(strict_types=1);

namespace OrillaCart\Reviews\Application\Dto;

use OrillaCart\Shared\Security\Shows;

#[Shows(Shows::ROUTES_RIGHT)]
final readonly class WrittenReviewView
{
    public function __construct(
        /** published or held (for the shop to approve; spam is told as held). A guest is always told held, whatever became of it. */
        public string $status,
        /** The review as kept; null for a guest's, kept or not (see Reviews::write()). */
        public ?ReviewView $review,
    ) {}
}

<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * An email as it would go: to whom, its subject, and its body as HTML and plain text; for an order's email, the
 * number of the order it shows, which only those who may look at orders see.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailPreviewView
{
    public function __construct(
        public string $to,
        public string $subject,
        public string $html,
        public string $text,
        #[Shows(Capability::VIEW_ORDERS)]
        public ?int $order = null,
    ) {}
}

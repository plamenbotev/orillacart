<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** Something the shop draws in an email, such as an order's items. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailPartView
{
    public function __construct(
        public string $name,
        public string $label,
        public string $help,
        /** The extension that brings it; null for the shop's own. */
        public ?string $extension = null,
    ) {}
}

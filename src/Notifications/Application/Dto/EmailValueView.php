<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** A value a text of an email may name, as {order_number}: its name, and what it is. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailValueView
{
    public function __construct(
        public string $name,
        public string $label,
        /** The extension whose field it is; null for the shop's own. */
        public ?string $extension = null,
    ) {}
}

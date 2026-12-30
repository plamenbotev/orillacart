<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** One of the shop's emails, as the screen lists them. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailItemView
{
    public function __construct(
        /** "order-shipped" */
        public string $name,
        /** The kind it is turned on and off by, "order_shipped"; one always sent, as a link asked for, has a kind that is not among the settings'. */
        public string $kind,
        /** Whether the shop wrote it itself. */
        public bool $edited,
        /** When the shop last saved it; null while it is the plugin's. */
        public ?string $updatedAt = null,
        /** What an extension calls its email, and whose it is; null for the shop's own. */
        public ?string $title = null,
        public ?string $extension = null,
    ) {}
}

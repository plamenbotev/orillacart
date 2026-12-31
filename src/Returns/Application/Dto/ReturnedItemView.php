<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * How many of one of the order's lines go back, or may.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ReturnedItemView
{
    public function __construct(
        public int $line,
        public string $name,
        public int $quantity,
        /** How many times its files were downloaded; null when it gives none. */
        public ?int $downloads = null,
        /** A download the customer lost the right to withdraw from (OrderView::withdrawalLostAt()). */
        public bool $withdrawalLost = false,
        /** The shop cannot establish which came first, downloading or declaring the withdrawal. */
        public bool $downloadTimingUnknown = false,
    ) {}
}

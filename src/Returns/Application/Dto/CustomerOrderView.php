<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/** An order of the logged-in customer's that the withdrawal page offers them. */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class CustomerOrderView
{
    public function __construct(
        public int $number,
        public string $placedAt,
    ) {}
}

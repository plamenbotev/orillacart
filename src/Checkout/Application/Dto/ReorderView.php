<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application\Dto;

use OrillaCart\Cart\Application\Dto\CartResult;
use OrillaCart\Shared\Security\Shows;

/**
 * The cart with an order's items in it again, and the names of those that could not go in.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ReorderView
{
    public function __construct(
        public CartResult $result,
        /** @var list<string> */
        public array $missed,
    ) {}
}

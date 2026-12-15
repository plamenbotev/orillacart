<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Domain\Event;

/**
 * A visitor's cart became another's: a customer's as they logged in (joined into their account's cart and deleted,
 * or the account's cart itself when they had none, under a new token either way), or the cart of the browser that
 * opened a cart prepared for it while holding one of its own. What followed the visitor's cart (a shopper's
 * agent's checkout session) follows the cart it is now. Not announced to WordPress.
 */
final readonly class CartClaimed
{
    public function __construct(
        public int $fromCartId,
        public int $intoCartId,
        /** The customer whose cart it is now; null for a visitor's. */
        public ?int $customerId,
    ) {}
}

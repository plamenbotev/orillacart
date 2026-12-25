<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\CartChanges;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;

/**
 * The cart checkout works from: what it holds, refused when it is empty or a cart rule refuses it.
 */
final readonly class CheckoutCart
{
    public function __construct(
        private CartReads $reads,
        private CartChanges $changes,
    ) {}

    /**
     * What the cart holds, for a change to it: a visitor's cart the customer logged in with becomes theirs first, as
     * every change to a cart makes it.
     *
     * @throws CheckoutRuleViolation for an empty cart, or one a cart rule refuses
     */
    public function claimedContents(CartOwner $owner): CartContents
    {
        $this->changes->claim($owner);

        return $this->contents($owner);
    }

    /**
     * @throws CheckoutRuleViolation for an empty cart, or one a cart rule refuses
     */
    public function contents(CartOwner $owner): CartContents
    {
        $contents = $this->reads->contents($owner) ?? throw new CheckoutRuleViolation('The cart is empty.', 'orillacart_cart_empty');
        if ($contents->refusals !== []) {
            throw new CheckoutRuleViolation(implode(' ', $contents->refusals), 'orillacart_cart_refused');
        }

        return $contents;
    }
}

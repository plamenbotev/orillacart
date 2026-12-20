<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CartResult;
use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * A cart read as it is, at the catalog's current prices: for the shopper (the view) and for checkout (the contents).
 * Reading changes nothing.
 */
final readonly class CartReads
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private CartViews $views,
        private Transactions $transactions,
    ) {}

    /**
     * The owner's cart as it is: reading it changes nothing (a visitor's cart a customer logged in with is claimed by
     * CartChanges::claim() or the first change, not here). Such a cart is priced and checked for the customer reading
     * it.
     */
    public function cart(CartOwner $owner): CartResult
    {
        $cart = $this->changes->held($owner);

        return new CartResult($cart === null ? CartView::empty() : $this->views->view($cart, $owner->customerId), null);
    }

    /**
     * What the cart holds, for checkout; null for no cart or an empty one.
     */
    public function contents(CartOwner $owner): ?CartContents
    {
        $cart = $this->changes->held($owner);

        return $cart === null ? null : $this->views->contents($cart, $owner->customerId);
    }

    /**
     * What the cart holds, by its id; null for no cart or an empty one.
     */
    public function contentsById(int $cartId): ?CartContents
    {
        // Locked in a transaction, where what is read is changed next (the items discounts give, PLAN 1127).
        $cart = $this->carts->find($cartId, $this->transactions->isOpen());

        return $cart === null ? null : $this->views->contents($cart);
    }

    /** A cart as the customer would see it now; null for one that is gone. */
    public function viewOf(int $cartId): ?CartView
    {
        $cart = $this->carts->find($cartId);

        return $cart === null ? null : $this->views->view($cart);
    }
}

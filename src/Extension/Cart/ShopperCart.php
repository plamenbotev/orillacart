<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Cart;

/**
 * The cart of the shopper whose page calls a route of the add-on's (Registry::shopperCart()), changed as the shop's own
 * buttons change it: at the catalog's prices, within the stock, past the cart rules. The page then draws its cart, its
 * mini cart and the checkout's summary anew by itself, when it called through window.orillacart.api().
 *
 * There is a shopper only in a route that is no GET, called from a page of the site (isHere()): not in a job, a page
 * being drawn, a call with an API key or one of the assistant's. Since version 45. What an add-on prints in the slots
 * of the cart and the checkout (the actions orillacart_cart_… and orillacart_checkout_…) may show() it too, since 68.
 */
interface ShopperCart
{
    /** Whether a shopper's page asks now; without one every other method throws a \LogicException, but show() in a slot of the cart or the checkout. */
    public function isHere(): bool;

    public function show(): ShownCart;

    /**
     * @param list<int> $optionIds     the options chosen, a variation's for a product with variations
     * @param list<int> $bundleChoices for a bundle, the variations chosen and the optional products added
     *
     * @throws CartRefused for a product not for sale, more than there is, or what a cart rule refuses
     */
    public function add(int $productId, int $quantity = 1, array $optionIds = [], array $bundleChoices = []): ShownCart;

    /**
     * How many of a line the shopper has from now on; 0 takes the line out.
     *
     * @throws CartRefused as add(), and for a line the cart does not have or whose quantity is not the shopper's
     */
    public function change(int $lineId, int $quantity): ShownCart;

    /** An empty cart of no browser's, to try an add-on on in a transaction that is rolled back: its own tests. */
    public function forTrying(): self;
}

<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CheckoutContact;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Shared\Domain\EmailAddress;
use Psr\Clock\ClockInterface;

/**
 * Who a cart at checkout belongs to: the email the shopper gave, and whether they ask to be reminded of the cart.
 */
final readonly class CartContacts
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private ClockInterface $clock,
    ) {}

    /**
     * The customer is at checkout with the cart: their email, and whether they ask to be reminded of the cart.
     *
     * @param (\Closure(string): bool)|null $mayRemind asked once a cart, when it asks for the first time to be
     *                                                reminded at an address (not again as the page sends the same
     *                                                answer), whether the address may be reminded of one more cart;
     *                                                no, and the cart keeps no reminder
     *
     * @return string|null a new token for the browser, when it has to be given one
     */
    public function atCheckout(CartOwner $owner, CheckoutContact $contact, ?string $locale, ?\Closure $mayRemind = null): ?string
    {
        return $this->changes->change(function () use ($owner, $contact, $locale, $mayRemind): ?string {
            [$cart, $newToken] = $this->changes->locked($owner);
            if ($cart === null) {
                return null;
            }
            $email = $contact->email === null || trim($contact->email) === '' ? null : strtolower(trim($contact->email));
            $remind = $contact->remind && $email !== null;
            $already = $cart->remind() && $cart->contactEmail() !== null && $email !== null && EmailAddress::key($cart->contactEmail()) === EmailAddress::key($email);
            if ($remind && !$already && $mayRemind !== null && !$mayRemind($email)) {
                $remind = false;
            }
            $cart->atCheckout($email, $remind, $locale, $this->clock->now());
            $this->carts->save($cart);

            return $newToken;
        });
    }
}

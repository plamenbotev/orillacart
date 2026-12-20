<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\Event\CartChanged;
use OrillaCart\Cart\Domain\Event\CartClaimed;
use OrillaCart\Forms\Application\FormUploads;
use Psr\Clock\ClockInterface;

/**
 * Another visitor's cart brought to this browser: the one a reminder's link names, or the one a shopper's agent
 * prepared. What it held joins the browser's filled cart, as far as there is room.
 */
final readonly class CartJoins
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private CartAddOnLines $addOns,
        private FormUploads $uploads,
        private ClockInterface $clock,
    ) {}

    /**
     * The visitor's cart a reminder's link brings back, to this browser, once they confirmed it (a mail scanner
     * opening the link brings nothing back): a cart of a customer's account is theirs to log in to instead. A
     * browser that holds a filled cart keeps it, and what the reminded cart held joins it, as far as it has room;
     * an empty one is replaced. The link works once either way.
     *
     * @param CartOwner|null $browser the cart this browser holds, if any
     *
     * @return string|null the token for the browser; null for no such cart
     */
    public function recover(#[\SensitiveParameter] string $token, ?CartOwner $browser = null): ?string
    {
        return $this->changes->change(function (\Closure $tell) use ($token, $browser): ?string {
            // Under their locks, the reminded cart first: the link works once, whoever opens it twice at once.
            $cart = $this->carts->findByRecoverToken($token, true);
            if ($cart === null || !$cart->hasRecoverToken($token) || $cart->customerId() !== null) {
                return null;
            }
            $held = $browser === null || $browser->token === null || $browser->token === '' ? null : $this->carts->findByToken($browser->token, true);
            $newToken = CartChanges::newToken();
            if ($held === null || $held->id() === $cart->id() || $held->isEmpty() || $held->customerId() !== null && $held->customerId() !== $browser->customerId) {
                $cart->recovered($newToken);
                $this->carts->save($cart);

                return $newToken;
            }
            $held->takeFrom($cart, $this->clock->now(), FormUploads::MAX_HELD);
            // The reminded cart lives on in this one: ordered, it counts as won back.
            $abandonedId = $cart->abandonedId();
            if ($held->abandonedId() === null && $abandonedId !== null) {
                $held->abandon($abandonedId);
            }
            $held->rekey($newToken);
            $this->addOns->keep($held);
            $this->carts->remove($cart);
            $this->carts->save($held);
            $this->uploads->holdNamed($held->fileHashes());
            $tell(new CartChanged($held->id(), $held->customerId()));

            return $newToken;
        });
    }

    /**
     * Joins a visitor's cart that was prepared for the shopper (by their AI agent) to the filled cart this browser
     * holds, as a reminder's link does (recover()): the browser keeps its cart and its token, what the prepared
     * cart held is added as far as there is room, and the prepared cart is gone. What followed it (the agent's
     * checkout session) follows the browser's cart from then on (CartClaimed).
     *
     * @return bool false when the browser holds no filled cart of its own, or the prepared cart is gone or an
     *              account's: nothing changed, and the prepared cart is the browser's to take as it is
     */
    public function joinTo(#[\SensitiveParameter] string $token, CartOwner $browser): bool
    {
        return $this->changes->change(function (\Closure $tell) use ($token, $browser): bool {
            // Under their locks, the prepared cart first, as recover() takes the reminded one.
            $cart = $this->carts->findByToken($token, true);
            if ($cart === null || $cart->customerId() !== null) {
                return false;
            }
            $held = $browser->token === null || $browser->token === '' ? null : $this->carts->findByToken($browser->token, true);
            if ($held === null || $held->id() === $cart->id() || $held->isEmpty() || $held->customerId() !== null && $held->customerId() !== $browser->customerId) {
                return false;
            }
            $from = $cart->id();
            $held->takeFrom($cart, $this->clock->now(), FormUploads::MAX_HELD);
            $this->addOns->keep($held);
            $this->carts->remove($cart);
            $this->carts->save($held);
            $this->uploads->holdNamed($held->fileHashes());
            $tell(new CartChanged($held->id(), $held->customerId()));
            $tell(new CartClaimed($from, $held->id(), $held->customerId()));

            return true;
        });
    }
}

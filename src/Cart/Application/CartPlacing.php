<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Cart\Domain\Event\CartOrdered;
use OrillaCart\Forms\Application\FormUploads;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * A cart while an order is placed from it: locked for the placement, marked with the order being placed, and given
 * back to the shopper as it was when the order's payment could not start.
 */
final readonly class CartPlacing
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private FormUploads $uploads,
        private Transactions $transactions,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
    ) {}

    /**
     * Locks the cart for placing an order from it, in the placement's transaction, and tells which order is
     * already being placed from it: a second submit of the same checkout waits here for the first, then
     * learns of its order instead of placing another.
     *
     * @param string|null $fingerprint the cart as checkout read it (CartContents::$fingerprint); the order is placed
     *                                 from that cart only, not from one emptied (by the order placed from it) or
     *                                 changed since
     *
     * @throws CartRuleViolation for a cart that is gone, emptied or changed since it was read
     */
    public function lockForOrder(int $cartId, ?string $fingerprint = null): ?int
    {
        $cart = $this->carts->find($cartId, true) ?? throw new CartRuleViolation('The cart is empty.', 'orillacart_cart_empty');
        $placing = $cart->orderBeingPlaced($this->clock->now());
        if ($placing !== null) {
            return $placing;
        }
        if ($cart->isEmpty()) {
            throw new CartRuleViolation('The cart is empty.', 'orillacart_cart_empty');
        }
        if ($fingerprint !== null && $cart->fingerprint() !== $fingerprint) {
            throw new CartRuleViolation('The cart changed while the order was being placed. Review it and try again.', 'orillacart_cart_changed');
        }

        return null;
    }

    /**
     * The order was saved from the cart, in the transaction that locked it; its payment is about to start. The mark
     * and what follows the cart (CartOrdered) are kept in that transaction, or in one of their own.
     */
    public function placing(int $cartId, int $orderId): void
    {
        $this->transactions->run(function () use ($cartId, $orderId): void {
            $cart = $this->carts->find($cartId);
            if ($cart !== null) {
                $cart->placing($orderId, $this->clock->now());
                $this->carts->save($cart);
                $this->events->dispatch(new CartOrdered($cartId, $orderId));
            }
        });
    }

    /** The order's payment could not start: the customer has the cart as it was, the files its lines name too. */
    public function notPlacing(int $cartId): void
    {
        $this->changes->change(function () use ($cartId): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart !== null) {
                $orderId = $cart->placingOrderId();
                if ($orderId !== null) {
                    // The cancelled order took them; ordered again, they would be refused as another order's.
                    $this->uploads->giveBack($orderId, $cart->fileHashes());
                }
                $cart->notPlacing();
                $this->carts->save($cart);
            }
        });
    }
}

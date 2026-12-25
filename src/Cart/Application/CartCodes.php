<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\Event\CartChanged;
use OrillaCart\Cart\Domain\GivenItem;
use Psr\Clock\ClockInterface;

/**
 * What a cart keeps for its discounts: the coupon and gift card codes checkout accepted, the store credit, and the
 * items its discounts give.
 */
final readonly class CartCodes
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private ClockInterface $clock,
    ) {}

    /**
     * Changes the gift card codes the customer entered.
     *
     * @param \Closure(list<string>): list<string> $change of the codes the cart holds, read under its lock
     */
    public function changeGiftCards(int $cartId, \Closure $change): void
    {
        $this->changed($cartId, fn(Cart $cart) => $cart->useGiftCards($change($cart->giftCards()), $this->clock->now()));
    }

    /** Whether they pay with their store credit. */
    public function useStoreCredit(int $cartId, bool $use): void
    {
        $this->changed($cartId, fn(Cart $cart) => $cart->useStoreCredit($use, $this->clock->now()));
    }

    /**
     * Changes the coupon codes of the cart, which checkout accepted.
     *
     * @param \Closure(list<string>): list<string> $change of the codes the cart holds, read under its lock
     */
    public function changeCoupons(int $cartId, \Closure $change): void
    {
        $this->changes->change(function (\Closure $tell) use ($cartId, $change): void {
            $cart = $this->changed($cartId, fn(Cart $cart) => $cart->useCoupons($change($cart->coupons()), $this->clock->now()));
            if ($cart !== null) {
                $tell(new CartChanged($cart->id(), $cart->customerId()));
            }
        });
    }

    /**
     * @param \Closure(Cart): void $change
     *
     * @return Cart|null the cart changed; null for one that is gone
     */
    private function changed(int $cartId, \Closure $change): ?Cart
    {
        return $this->changes->change(function () use ($cartId, $change): ?Cart {
            $cart = $this->carts->find($cartId, true);
            if ($cart !== null) {
                $change($cart);
                $this->carts->save($cart);
            }

            return $cart;
        });
    }

    /** Puts a coupon's code a reminder offered in the owner's cart (CheckoutCodes::offerCoupon() says that it is one). */
    public function offerCoupon(CartOwner $owner, string $code): ?string
    {
        return $this->changes->change(function () use ($owner, $code): ?string {
            [$cart, $newToken] = $this->changes->locked($owner);
            if ($cart === null) {
                return $newToken;
            }
            $cart->useCoupons([...$cart->coupons(), $code], $this->clock->now());
            $this->carts->save($cart);

            return $newToken;
        });
    }

    /**
     * Keeps the items discounts give in the cart in step with what they give now (Cart::keepGiven()).
     *
     * @param list<GivenItem> $items
     *
     * @return bool whether the cart changed
     */
    public function keepGiven(int $cartId, array $items): bool
    {
        return $this->changes->change(function () use ($cartId, $items): bool {
            $cart = $this->carts->find($cartId, true);
            if ($cart === null || !$cart->keepGiven($items, $this->clock->now())) {
                return false;
            }
            $this->carts->save($cart);

            return true;
        });
    }
}

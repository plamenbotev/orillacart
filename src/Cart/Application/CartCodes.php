<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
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
     * Keeps the gift card codes the customer entered, and whether they pay with their store credit.
     *
     * @param list<string> $codes
     */
    public function useGiftCards(int $cartId, array $codes, bool $storeCredit): void
    {
        $this->changes->change(function () use ($cartId, $codes, $storeCredit): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart !== null) {
                $cart->useGiftCards($codes, $this->clock->now());
                $cart->useStoreCredit($storeCredit, $this->clock->now());
                $this->carts->save($cart);
            }
        });
    }

    /**
     * Keeps the coupon codes checkout accepted for the cart.
     *
     * @param list<string> $codes
     */
    public function useCoupons(int $cartId, array $codes): void
    {
        $this->changes->change(function (\Closure $tell) use ($cartId, $codes): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart !== null) {
                $cart->useCoupons($codes, $this->clock->now());
                $this->carts->save($cart);
                $tell(new CartChanged($cart->id(), $cart->customerId()));
            }
        });
    }

    /** Puts a coupon code a reminder offered in the owner's cart; checkout decides whether it holds. */
    public function offerCoupon(CartOwner $owner, string $code): ?string
    {
        return $this->changes->change(function () use ($owner, $code): ?string {
            [$cart, $newToken] = $this->changes->locked($owner);
            if ($cart === null || trim($code) === '') {
                return $newToken;
            }
            $cart->useCoupons([...$cart->coupons(), trim($code)], $this->clock->now());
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

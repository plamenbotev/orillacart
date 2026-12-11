<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Application\Dto;

use OrillaCart\Shared\Domain\Text;

/**
 * The coupons that hold for an order, and why the others do not.
 */
final readonly class AppliedDiscounts
{
    /**
     * @param list<AppliedCoupon>   $coupons in the order they were entered
     * @param array<string, Text> $refused why, by code
     * @param list<array{productId: int, quantity: int, code: string, description: string}> $gifts items the
     *        coupons give that the order does not hold yet (a free gift, the items buy-get gives free), with the
     *        coupon that gives each: the cart is given them (GivenItems)
     */
    public function __construct(
        public array $coupons = [],
        public array $refused = [],
        public array $gifts = [],
    ) {}

    /** Whether the free shipping covers every way to ship, not only the cheapest. */
    public function freeShippingEveryRate(): bool
    {
        foreach ($this->coupons as $coupon) {
            if ($coupon->freeShippingEveryRate) {
                return true;
            }
        }

        return false;
    }

    public function freeShipping(): bool
    {
        foreach ($this->coupons as $coupon) {
            if ($coupon->freeShipping) {
                return true;
            }
        }

        return false;
    }
}

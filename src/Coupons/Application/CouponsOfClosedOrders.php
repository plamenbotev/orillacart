<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Application;

use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Coupons\Domain\RedemptionRepository;
use OrillaCart\Ordering\Application\Dto\OrderDiscountView;
use OrillaCart\Ordering\Application\GivenBackOnClosing;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;

/**
 * An order that closed unpaid gave its codes' uses back. Paid late, it takes them again, past a limit others
 * reached in the meantime (the customer paid the discounted price: Discounts::reclaim). Not past the customer's
 * own (Coupon::customerRefusal()): a code each customer uses once, used on another order since, or a first order's code
 * when they ordered since, would discount them twice. Ordering asks
 * before it opens the order again (GivenBackOnClosing).
 */
final readonly class CouponsOfClosedOrders implements GivenBackOnClosing
{
    public function __construct(
        private CouponRepository $coupons,
        private RedemptionRepository $redemptions,
        private OrderService $orders,
        private Discounts $discounts,
    ) {}

    public function refusal(int $orderId): ?string
    {
        if ($this->redemptions->ofOrder($orderId) !== []) {
            return null;
        }
        try {
            $order = $this->orders->order($orderId);
        } catch (OrderNotFound) {
            return null;
        }
        // Asked with the order locked, the coupons locked at this first read (PLAN 1127), as Discounts::reclaim()
        // locks them after: read before, what the transaction saw of them was fixed before the lock was waited for.
        $coupons = $this->coupons->findByCodes(array_map(static fn(OrderDiscountView $discount): string => $discount->code, $order->discounts), true);
        $firstOrder = null;
        foreach ($coupons as $coupon) {
            if (!$coupon->dependsOnWho()) {
                continue;
            }
            $firstOrder ??= !$this->orders->hasOrdered($order->customerId, $order->email, $orderId, current: true);
            $refusal = $this->discounts->customerRefusal($coupon, $order->customerId, $order->email, $firstOrder);
            // A group left since takes nothing back, as a coupon that ended since does not: it was theirs when they ordered.
            if ($refusal !== null && $refusal !== Coupon::NOT_IN_GROUP) {
                return $refusal === Coupon::NOT_FIRST_ORDER
                    ? \sprintf('the customer ordered since, and the code %s is for a first order only', $coupon->code())
                    : \sprintf('the customer used the code %s, once a customer, on another order since', $coupon->code());
            }
        }

        return null;
    }
}

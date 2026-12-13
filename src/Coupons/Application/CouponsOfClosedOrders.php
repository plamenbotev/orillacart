<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Application;

use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Coupons\Domain\RedemptionRepository;
use OrillaCart\Ordering\Application\Dto\OrderDiscountView;
use OrillaCart\Ordering\Application\GivenBackOnClosing;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;

/**
 * An order that closed unpaid gave its codes' uses back. Paid late, it takes them again, past a limit others
 * reached in the meantime (the customer paid the discounted price: Discounts::reclaim). Not past the customer's
 * own: a code each customer uses once, used on another order since, would discount them twice. Ordering asks
 * before it opens the order again (GivenBackOnClosing).
 */
final readonly class CouponsOfClosedOrders implements GivenBackOnClosing
{
    public function __construct(
        private CouponRepository $coupons,
        private RedemptionRepository $redemptions,
        private OrderService $orders,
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
        $coupons = $this->coupons->findByCodes(array_map(static fn(OrderDiscountView $discount): string => $discount->code, $order->discounts));
        foreach ($coupons as $coupon) {
            $each = $coupon->terms()->perCustomerLimit;
            if ($each !== null && $this->redemptions->countByCustomer($coupon->id(), $order->customerId, $order->email, true) >= $each) {
                return \sprintf('the customer used the code %s, once a customer, on another order since', $coupon->code());
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\CartPlacing;
use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Application\Dto\AppliedDiscounts;
use OrillaCart\GiftCards\Application\Dto\GiftCardPlan;
use OrillaCart\GiftCards\Application\GiftCardPayments;
use OrillaCart\GiftCards\Domain\GiftCardRuleViolation;
use OrillaCart\Ordering\Application\Dto\NewOrder;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Records a checked order from its cart in one transaction: under the cart's lock, the order with its stock, the
 * coupons' uses, what the gift cards pay, and the cart marked as being ordered from.
 */
final readonly class OrderRecording
{
    public function __construct(
        private Transactions $transactions,
        private CartPlacing $placing,
        private OrderService $orders,
        private Discounts $discounts,
        private GiftCardPayments $giftCards,
        private OrderPayments $orderPayments,
    ) {}

    /**
     * @param \Closure(): NewOrder $order the order to record, made inside the transaction (made anew when it is
     *                                    tried again)
     *
     * @throws CheckoutRuleViolation while an order is being placed from the cart, or a gift card can no longer pay
     * @throws CartRuleViolation     for a cart emptied or changed since it was priced
     */
    public function record(CartContents $contents, \Closure $order, AppliedDiscounts $discounts, GiftCardPlan $plan): OrderView
    {
        return $this->transactions->runRetrying(function () use ($contents, $order, $discounts, $plan): OrderView {
            return $this->claimed($contents, function () use ($order, $discounts, $plan): OrderView {
                $new = $order();

                return $this->redeemed($discounts, $plan, $new->customerId, $new->email, $this->orders->place($new), $new->paymentGateway === null);
            });
        });
    }

    /**
     * Places the order from the cart under the cart's lock, in the placement's transaction: a second submit of
     * the same checkout waits for the first and is then refused instead of placing the order twice, whether it
     * finds the order still being placed or the cart emptied by it (a resubmit that priced before the cart was
     * cleared).
     *
     * @param \Closure(): OrderView $place
     *
     * @param-immediately-invoked-callable $place
     *
     * @throws CheckoutRuleViolation while an order is being placed from the cart
     * @throws CartRuleViolation     for a cart emptied or changed since it was priced
     */
    private function claimed(CartContents $contents, \Closure $place): OrderView
    {
        $cartId = $contents->cartId;
        if ($this->placing->lockForOrder($cartId, $contents->fingerprint) !== null) {
            throw new CheckoutRuleViolation('This order is already being placed. Wait a moment, then look at your email or your account.', 'orillacart_order_in_progress');
        }
        $order = $place();
        $this->placing->placing($cartId, $order->number);

        return $order;
    }

    /**
     * Counts the coupons' uses for the order, and takes what gift cards pay, in its transaction.
     */
    private function redeemed(AppliedDiscounts $discounts, GiftCardPlan $plan, ?int $customerId, string $email, OrderView $order, bool $free): OrderView
    {
        $this->discounts->redeem($order->number, $discounts->coupons, $customerId, $email);
        if ($plan->uses !== []) {
            try {
                $this->giftCards->pay($order->number, $plan, $order->currency);
            } catch (GiftCardRuleViolation $e) {
                throw new CheckoutRuleViolation($e->text, $e->errorCode, $e);
            }
            // As the payment will be asked for: the rest the gift cards left.
            $order = $this->orders->order($order->number);
        }
        if ($free) {
            // Nothing to pay: paid with the order, in its transaction, so a free order is never left unpaid.
            $this->orderPayments->markPaid($order->number, null);
        }

        return $order;
    }
}

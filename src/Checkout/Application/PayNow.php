<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Coupons\Domain\CouponRuleViolation;
use OrillaCart\Extension\Checkout\FeeItem;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Inventory\Domain\InsufficientStock;
use OrillaCart\Ordering\Application\Dto\NewOrderFee;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Application\ReceiptLinkExpired;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Ordering\Domain\WhoIsTold;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Payment\Application\Dto\StartPayment;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Payment\Application\Payments;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Http\Security\CallerKeys;

/**
 * Paying an order later, from its receipt: one waiting for its money (an offline payment the customer would
 * rather make online, a provider page they closed) or one whose payment failed. The customer may choose any
 * method the shop offers for the billing country; the order then waits for that payment. Not while a payment of it
 * is held for the shop to check: that one may have taken the money. A failed order is paid only
 * within the payment window of its last try, and only as the shop would still sell it (checkStillSo()).
 */
final readonly class PayNow
{
    public function __construct(
        private OrderService $orders,
        private OrderPayments $orderPayments,
        private PaymentOptions $paymentOptions,
        private Payments $payments,
        private OrderLinks $links,
        private OrderFees $fees,
        private Currencies $currencies,
        private OrderPricing $pricing,
        private SettingsService $settings,
        private CallerKeys $callers,
        private ShopperLocks $shopperLocks,
        private CheckoutFields $fields,
    ) {}

    /**
     * The ways the order can be paid now; none when it is paid, closed or being fulfilled. Only those that would cost
     * this order the fee it was priced with, which it keeps: its own way to pay, and those whose fee on it is the
     * same, or none when it has none. A fee the shop set or changed since does not count. The fees add-ons ask are
     * compared as they ask them now, of its own way to pay and of each other.
     *
     * @return list<PaymentOptionView>
     */
    public function methods(OrderView $order): array
    {
        if (!$order->payable || Money::of($order->total)->isZero() || $this->payments->isHeld($order->number)) {
            return [];
        }
        $decimals = $this->currencies->decimals($order->currency);
        // The fee the order was priced with: its line named as its way to pay names its fee.
        $label = $order->paymentGateway === null ? null : $this->paymentOptions->fee($order->paymentGateway)?->label;
        $line = $label === null ? null : array_find($order->fees, static fn(NewOrderFee $fee): bool => $fee->label === $label);
        $charged = $line === null ? null : Money::of($line->amount)->format($decimals);
        // What each would add to this order, as checkout prices it: of the items less discounts, and shipping.
        $base = Money::of($order->subtotal)->subtract(Money::of($order->discountTotal))->add(Money::of($order->shippingTotal));
        $would = function (string $gateway) use ($base, $order, $decimals): ?string {
            $fee = $this->fees->paymentFee($gateway, $this->currencies->back($base, $order->currency));

            return $fee === null ? null : $this->currencies->amount($fee, $order->currency)->format($decimals);
        };

        return array_values(array_filter(
            $this->paymentOptions->available($order->billing->country, $order->currency),
            fn(PaymentOptionView $method): bool => $method->gateway === $order->paymentGateway
                || ($would($method->gateway) === $charged && $this->fees->sameAddOnFees($this->feeQuery($order, $order->paymentGateway), $this->feeQuery($order, $method->gateway))),
        ));
    }

    /** The order as its add-ons' fees were asked about it at checkout (OrderPricing), in the shop's currency. */
    private function feeQuery(OrderView $order, ?string $gateway): FeeQuery
    {
        $back = fn(Money $amount): string => (string) $this->currencies->back($amount, $order->currency);
        $net = static fn(OrderLineView $line): Money => Money::of($line->total)->subtract(Money::of($line->discount));

        return new FeeQuery(
            array_values(array_map(static fn(OrderLineView $line): FeeItem => new FeeItem($line->productId, $line->variationId, $line->name, $line->quantity, $back($net($line))), array_filter($order->lines, static fn(OrderLineView $line): bool => $line->charge === null))),
            $back(Money::of($order->subtotal)->subtract(Money::of($order->discountTotal))),
            $back(Money::of($order->shippingTotal)),
            $order->shippingOption,
            $gateway,
            ($order->shippingAddress ?? $order->billing)->country,
            $order->customerId,
            $this->settings->current()->currency,
        );
    }

    /**
     * @throws OrderNotFound              for a receipt link the shop never made
     * @throws ReceiptLinkExpired         for one too old
     * @throws CheckoutRuleViolation      for an order that cannot be paid now, a method the shop does not offer
     *                                    for it, or a failed order whose items sold out, whose prices
     *                                    changed or whose coupon no longer holds since
     * @throws PaymentProviderUnavailable when the payment cannot start; the order stays as it was
     */
    public function pay(string $receipt, PayOrder $command, string $caller = ''): PlacedOrderView
    {
        try {
            return $this->payHeld($receipt, $command, $caller);
        } finally {
            $this->shopperLocks->releaseAll();
        }
    }

    /** pay(), the shopper's lock let go of after it, whatever happened. */
    private function payHeld(string $receipt, PayOrder $command, string $caller): PlacedOrderView
    {
        $order = $this->orders->byReceipt($receipt);
        // A payment held for the shop to check may have taken the money: paying again could take it twice.
        if (!$order->payable || $this->payments->isHeld($order->number)) {
            throw new CheckoutRuleViolation('This order cannot be paid now.', 'orillacart_order_not_payable');
        }
        if (!\in_array($command->payment, array_map(static fn(PaymentOptionView $method): string => $method->gateway, $this->methods($order)), true)) {
            throw new CheckoutRuleViolation('Choose how to pay.', 'orillacart_payment_required');
        }
        // One payment of the order at a time (PLAN 1007): two presses of Pay now wait for each other, and the payments
        // it had are closed at their provider before it changes, so a customer who left one open is not charged twice.
        if (!$this->shopperLocks->hold('order:' . $order->number)) {
            throw new CheckoutRuleViolation('This order is being paid right now. Wait a moment, then look at it again.', 'orillacart_order_in_progress');
        }
        try {
            $this->payments->closeOpen($order->number);
        } catch (PaymentRuleViolation $e) {
            throw new CheckoutRuleViolation($e->text, $e->errorCode, $e);
        }
        $failed = $order->status === 'failed';
        if ($failed) {
            $this->checkStillSo($order);
        }
        // An order moved to a transfer waits for it as one placed that way does, keeping its stock for the shop's
        // days: it counts against the few each shopper may have waiting (UnpaidOrderLimit), or placing orders to pay
        // online and changing each here would hold a limited run with orders never paid.
        $offline = $this->paymentOptions->paidOffline();
        $most = $this->settings->current()->unpaidOrdersEach;
        $callerKey = null;
        if (\in_array($command->payment, $offline, true) && !$order->test && !($order->status === 'on_hold' && \in_array($order->paymentGateway, $offline, true))) {
            $callerKey = $order->customerId === null && $caller !== '' ? $this->callers->of($caller) : null;
            // Counted and moved in the shopper's turn, as checkout counts and places (PLAN 1008).
            $who = $order->customerId !== null ? 'customer:' . $order->customerId : ($callerKey !== null ? 'caller:' . $callerKey : null);
            if ($most !== null && $who !== null && !$this->shopperLocks->hold($who)) {
                throw new CheckoutRuleViolation('Another of your orders is being placed right now. Wait a moment, then place this one again.', 'orillacart_order_in_progress');
            }
            $waiting = match (true) {
                $most === null => 0,
                $order->customerId !== null => $this->orders->countUnpaidOnHold($order->customerId, $offline),
                $callerKey !== null => $this->orders->countUnpaidOnHoldOfCaller($callerKey, $offline),
                default => 0,
            };
            if ($most !== null && $waiting >= $most) {
                throw new CheckoutRuleViolation('Too many orders wait for a payment like this one. Choose another way to pay, or pay for the orders that wait first.', 'orillacart_too_many_unpaid_orders');
            }
        }
        try {
            $this->orderPayments->awaitPayment($order->number, $command->payment, $this->paymentOptions->name($command->payment), $this->paymentOptions->receiptNote($command->payment), $this->paymentOptions->shopName($command->payment), $callerKey);
        } catch (InsufficientStock) {
            throw new CheckoutRuleViolation('Some of the items sold out since: this order cannot be paid any more. Order them again from the shop.', 'orillacart_out_of_stock');
        } catch (OrderRuleViolation $e) {
            throw new CheckoutRuleViolation($e->text, 'orillacart_order_not_payable', $e);
        } catch (CouponRuleViolation $e) {
            // Its coupon was used up since it failed: paying it now would take a use past the limit.
            throw new CheckoutRuleViolation($e->text, $e->errorCode, $e);
        }
        $receiptUrl = $this->links->receiptUrl($order->number);
        // A failed order opened again may now owe more: gift cards that no longer had their share left it to pay.
        $order = $this->orders->order($order->number);
        try {
            $payment = $this->payments->start(StartPayment::forOrder($order, $command->payment));
        } catch (PaymentProviderUnavailable $e) {
            // An order that had failed fails again, giving its stock back; one that waited goes on waiting.
            if ($failed) {
                $this->orderPayments->fail($order->number, 'The payment could not start.');
            }

            throw $e;
        }
        if ($payment->isOffline()) {
            // The shop heard of the order when it was placed.
            $this->orderPayments->hold($order->number, told: WhoIsTold::Customer);
        }
        $placed = $this->orders->order($order->number);

        return new PlacedOrderView($placed->number, $placed->status, $placed->total, $receiptUrl, $payment->redirectUrl);
    }

    /**
     * A failed order is paid as it was placed only while the shop would still sell it so: priced again now, its
     * items, their tax, and its shipping and the tax on it come to what the order says, and each of its coupons
     * still holds (on, not ended, a first order's still the first, the order still its least). Otherwise the
     * customer orders again from the shop.
     *
     * @throws CheckoutRuleViolation
     */
    private function checkStillSo(OrderView $order): void
    {
        // Priced as it was kept (PricingRequest::forOrder()): its changes, charges, answers, gift and add-on lines,
        // reverse charge and the prices the shop set, as editing prices it; the rest at the catalog's prices now.
        try {
            $priced = $this->pricing->price(PricingRequest::forOrder($order, $this->fields->keptValues($order->fields))->atCatalogPrices());
        } catch (CheckoutRuleViolation $e) {
            throw new CheckoutRuleViolation('Some of the items sold out or are no longer sold: this order cannot be paid any more. Order them again from the shop.', 'orillacart_out_of_stock', $e);
        }
        $applied = array_map(static fn(AppliedCoupon $coupon): string => $coupon->code, $priced['discounts']->coupons);
        foreach ($order->discounts as $discount) {
            $refused = $priced['discounts']->refused[$discount->code] ?? null;
            if ($refused !== null || !\in_array($discount->code, $applied, true)) {
                throw new CheckoutRuleViolation('The code %1$s no longer holds for this order: %2$s Order again from the shop.', 'orillacart_coupon_refused', values: [$discount->code, $refused ?? new Text('This code is not valid.')]);
            }
        }
        $decimals = $this->currencies->decimals($order->currency);
        $now = array_reduce($priced['lines'], static fn(Money $sum, array $line): Money => $sum->add($line['total'])->subtract($line['discount']), Money::zero());
        $then = array_reduce($order->lines, static fn(Money $sum, OrderLineView $line): Money => $sum->add(Money::of($line->total))->subtract(Money::of($line->discount)), Money::zero());
        $same = static fn(Money $now, string $then): bool => $now->rounded($decimals)->compare(Money::of($then)->rounded($decimals)) === 0;
        $bill = $priced['bill'];
        // Shipped the way it was: the rate is still offered, at what it cost; and the tax is still what it was.
        $shipped = $order->shippingOption === null || ($priced['chosen']?->id === $order->shippingOption && $same($bill->shipping(), $order->shippingTotal) && $same($bill->shippingTax(), $order->shippingTax));
        if ($now->rounded($decimals)->compare($then->rounded($decimals)) !== 0 || !$same($bill->itemsTax(), $order->itemsTax) || !$shipped) {
            throw new CheckoutRuleViolation('The prices changed since the payment of this order failed, so it cannot be paid any more. Order again from the shop.', 'orillacart_order_not_payable');
        }
    }
}

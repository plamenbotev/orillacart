<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Extension\Checkout\Fee;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Extension\Checkout\OrderFee;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** Paying an order again from its receipt. */
final class PayNowTest extends TestCase
{
    private TestShop $shop;
    private int $rate;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('100', weight: '1', stockMode: 'always_available'));
        $this->shop->paymentMethods->update('stripe', new SavePaymentMethod('Card', true, settings: ['secret_key' => 'sk_live_shop', 'webhook_secret' => 'whsec_shop']));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true, 2));
        $this->rate = $this->shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Bulgaria', '5', regions: ['BG'])]))->rates[0]->id;
    }

    public function testAnOrderWhosePaymentIsHeldIsNotPaidAgainAndTheShopIsAskedToLook(): void
    {
        $placed = $this->place('stripe');
        // Stripe took the money and does not say how much: the payment waits for the shop.
        $this->shop->stripeApi->sessions['cs_test_1']['amount_total'] = null;
        $this->shop->stripeApi->complete('cs_test_1');
        $this->shop->outcomes->returned('stripe', $this->shop->paymentUrls->query('stripe', 1) + ['session_id' => 'cs_test_1'], false);

        $order = $this->shop->orders->order($placed->number);
        self::assertSame('on_hold', $order->status);
        self::assertStringContainsString('The payment through stripe (transaction pi_1) waits for the shop', (string) $order->attention);
        self::assertSame([], $this->shop->payNow->methods($order), 'no way to pay is offered');
        try {
            $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('stripe'));
            self::fail('paid again while the first payment is held');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_order_not_payable', $e->errorCode);
        }
        self::assertCount(1, $this->shop->stripeApi->sessions, 'no second session');
        self::assertSame('on_hold', $this->shop->orders->order($placed->number)->status);
    }

    public function testPayingAgainDoesNotStartThePaymentWindowOver(): void
    {
        $placed = $this->place('stripe');
        $this->shop->clock->modify('+2 hours');
        $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('stripe'));

        $this->shop->clock->modify('+61 minutes');

        self::assertSame(1, $this->shop->orderPayments->cancelAbandoned());
        self::assertSame('cancelled', $this->shop->orders->order($placed->number)->status);
    }

    public function testAnOrderThatWaitedForATransferIsGivenTheWholeWindowToPayOnline(): void
    {
        $placed = $this->place('bank_transfer');
        $this->shop->clock->modify('+2 days');
        $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('stripe'));

        $this->shop->clock->modify('+2 hours');

        self::assertSame(0, $this->shop->orderPayments->cancelAbandoned());
        self::assertSame('pending_payment', $this->shop->orders->order($placed->number)->status);
    }

    public function testAStripeSessionEndsWithThePaymentWindow(): void
    {
        $placed = $this->place('stripe');
        $start = $this->shop->clock->now()->getTimestamp();
        // After Stripe was asked which account the key is of (PLAN 1125).
        self::assertSame($start + 3 * 3600, $this->shop->stripeApi->requests[1]['params']['expires_at']);

        // Ten minutes left of the window: Stripe takes half an hour at least.
        $this->shop->clock->modify('+170 minutes');
        $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('stripe'));

        $created = array_values(array_filter($this->shop->stripeApi->requests, static fn(array $request): bool => $request['path'] === '/v1/checkout/sessions' && $request['method'] === 'POST'));
        self::assertSame($this->shop->clock->now()->getTimestamp() + 1860, $created[\count($created) - 1]['params']['expires_at'] ?? null);
    }

    /**
     * PLAN 1007: an order has one payment the customer may still finish. Paying again closes the session left open,
     * so the order cannot be paid twice; one that may have taken the money, or a provider that cannot be asked,
     * starts no other and leaves the order as it was.
     */
    public function testPayingAgainClosesThePaymentLeftOpen(): void
    {
        $placed = $this->place('stripe');
        $receipt = $this->shop->receipts->issue($placed->number);

        $this->shop->payNow->pay($receipt, new PayOrder('stripe'));
        self::assertSame('expired', $this->shop->stripeApi->sessions['cs_test_1']['status'], 'the first can no longer be paid');
        self::assertSame('open', $this->shop->stripeApi->sessions['cs_test_2']['status']);
        self::assertSame([], $this->shop->shopperLocks->holding, 'the order\'s turn let go of');

        // The second was paid at Stripe, and the shop has not heard yet.
        $this->shop->stripeApi->complete('cs_test_2');
        foreach (['stripe', 'bank_transfer'] as $again) {
            try {
                $this->shop->payNow->pay($receipt, new PayOrder($again));
                self::fail('It may be paid already.');
            } catch (CheckoutRuleViolation $e) {
                self::assertSame('orillacart_earlier_payment_open', $e->errorCode, $again);
            }
        }
        self::assertCount(2, $this->shop->stripeApi->sessions, 'no third');
        self::assertSame('stripe', $this->shop->orders->order($placed->number)->paymentGateway, 'the order as it was');
    }

    public function testNoOtherPaymentStartsWhileTheOpenOneCannotBeClosed(): void
    {
        $placed = $this->place('stripe');
        $receipt = $this->shop->receipts->issue($placed->number);
        $this->shop->stripeApi->reachable = false;
        try {
            $this->shop->payNow->pay($receipt, new PayOrder('bank_transfer'));
            self::fail('Stripe could not be asked.');
        } catch (CheckoutRuleViolation $e) {
            self::assertStringContainsString('Stripe is not available right now', $e->getMessage());
        }
        self::assertSame('stripe', $this->shop->orders->order($placed->number)->paymentGateway);
        $this->shop->stripeApi->reachable = true;

        $this->shop->shopperLocks->busy = ['order:' . $placed->number];
        try {
            $this->shop->payNow->pay($receipt, new PayOrder('stripe'));
            self::fail('Paid from another tab right now.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_order_in_progress', $e->errorCode);
        }
        self::assertCount(1, $this->shop->stripeApi->sessions);
    }

    public function testAPayPalOrderLeftOpenIsClosedOnlyWhileNothingWasCaptured(): void
    {
        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, 3, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1']));
        $placed = $this->place('paypal');
        $receipt = $this->shop->receipts->issue($placed->number);
        $this->shop->payPalApi->orderStatus['PAYPAL-1'] = 'APPROVED';
        $this->shop->payNow->pay($receipt, new PayOrder('paypal'));
        self::assertCount(2, $this->shop->payPalApi->created, 'approved but not captured: closed, and another starts');

        $this->shop->payPalApi->orderStatus['PAYPAL-2'] = 'COMPLETED';
        $this->shop->payPalApi->captured[] = 'PAYPAL-2';
        try {
            $this->shop->payNow->pay($receipt, new PayOrder('paypal'));
            self::fail('captured');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_earlier_payment_open', $e->errorCode);
        }
        self::assertCount(2, $this->shop->payPalApi->created);
    }

    public function testAWayToPayThatCostsAnAddOnsFeeIsNotOfferedForAnOrderPricedWithoutIt(): void
    {
        $this->shop->paymentMethods->update('cash_on_delivery', new SavePaymentMethod('Cash', true, 3));
        $fee = new class implements OrderFee {
            public bool $fails = false;

            public function id(): string
            {
                return 'cod';
            }

            public function fee(FeeQuery $query): ?Fee
            {
                if ($this->fails) {
                    throw new \RuntimeException('down');
                }

                return $query->paymentMethod === 'cash_on_delivery' ? new Fee('Cash on delivery', '2.50') : null;
            }
        };
        $this->shop->extensions->fees[] = $fee;
        $byTransfer = $this->shop->orders->order($this->place('bank_transfer')->number);
        $byCash = $this->shop->orders->order($this->place('cash_on_delivery')->number);
        $offered = fn(OrderView $order): array => array_map(static fn(PaymentOptionView $method): string => $method->gateway, $this->shop->payNow->methods($order));

        self::assertSame(['bank_transfer', 'stripe'], $offered($byTransfer));
        self::assertSame(['cash_on_delivery'], $offered($byCash));
        try {
            $this->shop->payNow->pay($this->shop->receipts->issue($byTransfer->number), new PayOrder('cash_on_delivery'));
            self::fail('paid in a way that costs more than the order was priced with');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_payment_required', $e->errorCode);
        }

        $fee->fails = true;
        self::assertSame(['bank_transfer'], $offered($byTransfer), 'what it would cost is not known now');
    }

    private function place(string $payment): PlacedOrderView
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$this->rate}", payment: $payment));
    }
}

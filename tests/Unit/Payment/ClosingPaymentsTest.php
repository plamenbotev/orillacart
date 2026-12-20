<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** Closing the payment a customer left open before the order is paid again (PLAN 1070, 1077). */
final class ClosingPaymentsTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('100', 'virtual', stockMode: 'always_available'));
        $this->shop->paymentMethods->update('stripe', new SavePaymentMethod('Card', true, settings: ['secret_key' => 'sk_live_shop', 'webhook_secret' => 'whsec_shop']));
        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, 3, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1']));
    }

    /**
     * F34: PayPal says the order is approved and not captured; before the shop cancels its payment, the customer's
     * return in another tab captures it. The cancel is decided on the payment as it is then, not on the copy read
     * before PayPal was asked: the paid payment stays completed, and no other starts.
     */
    public function testAPaymentPaidWhileItsProviderWasAskedIsNotCancelledOverIt(): void
    {
        $placed = $this->place('paypal');
        $receipt = $this->shop->receipts->issue($placed->number);
        $this->shop->payPalApi->orderStatus['PAYPAL-1'] = 'APPROVED';
        $records = $this->shop->paymentRecords;
        $this->shop->payPalApi->whileTelling = function () use ($records): void {
            // Another request's copy of the row, saved as it committed.
            $paid = clone $records->payments[1];
            $paid->complete('CAPTURE-PAYPAL-1', new \DateTimeImmutable());
            $records->payments[1] = $paid;
        };

        try {
            $this->shop->payNow->pay($receipt, new PayOrder('paypal'));
            self::fail('It was paid meanwhile.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_earlier_payment_open', $e->errorCode);
        }

        self::assertSame(PaymentStatus::Completed, $records->payments[1]->status(), 'not cancelled over the money');
        self::assertCount(1, $this->shop->payPalApi->created, 'no second payment');
    }

    /**
     * F10: the shop moved to another Stripe account, which knows nothing of the session left open: Stripe answers
     * "no such session" to closing it and to reading it. The session is read as gone, as the hourly check reads it,
     * so Pay now starts the new payment instead of failing.
     */
    public function testASessionStripeNoLongerKnowsIsClosedNotAnError(): void
    {
        $placed = $this->place('stripe');
        $receipt = $this->shop->receipts->issue($placed->number);
        unset($this->shop->stripeApi->sessions['cs_test_1']);

        $this->shop->payNow->pay($receipt, new PayOrder('stripe'));

        self::assertSame(PaymentStatus::Cancelled, $this->shop->paymentRecords->payments[1]->status());
        self::assertArrayHasKey('cs_test_2', $this->shop->stripeApi->sessions, 'the new payment started');
    }

    /** Stripe still working on the same request (409) is not a refusal: the customer is asked to try again. */
    public function testStripeBusyWithTheSessionLeavesItOpenAndStartsNoOther(): void
    {
        $placed = $this->place('stripe');
        $receipt = $this->shop->receipts->issue($placed->number);
        $this->shop->stripeApi->refuses = ['request' => 'POST /v1/checkout/sessions/cs_test_1/expire', 'code' => 'lock_timeout', 'message' => 'This object cannot be accessed right now.', 'status' => 409];

        try {
            $this->shop->payNow->pay($receipt, new PayOrder('stripe'));
            self::fail('Stripe is busy with it.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_payment_provider_unavailable', $e->errorCode);
        }

        self::assertSame(PaymentStatus::Pending, $this->shop->paymentRecords->payments[1]->status());
        self::assertCount(1, $this->shop->stripeApi->sessions);
    }

    private function place(string $payment): PlacedOrderView
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: $payment));
    }
}

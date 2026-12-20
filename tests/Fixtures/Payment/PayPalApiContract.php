<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Dto\PayPalAccount;
use OrillaCart\Payment\Application\Dto\PayPalNotification;
use OrillaCart\Payment\Application\Dto\PayPalOrderRequest;
use OrillaCart\Payment\Application\PayPal\PayPalApi;
use OrillaCart\Payment\Application\PayPal\PayPalRefused;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use PHPUnit\Framework\TestCase;

/**
 * What asking PayPal answers, the site's client against a stand-in of PayPal's API (FakePayPalServer, never the live
 * one) and the tests' PayPal alike (PLAN 1160): an order is made with its approval link and awaits the buyer; once
 * approved it is captured for its amount, once however often asked under one request id; a refund is made once per
 * request id and told of with its amount, capture and the shop's id; a refund PayPal says no to is refused with
 * PayPal's issue; an order PayPal does not know is none; wrong keys or no answer are unavailable; a webhook is
 * verified as PayPal says.
 */
abstract class PayPalApiContract extends TestCase
{
    abstract protected function api(): PayPalApi;

    /** The buyer approves the order at PayPal. */
    abstract protected function approve(string $orderId): void;

    /** PayPal refuses the next refunds, with this issue. */
    abstract protected function refuseRefunds(string $issue): void;

    /** PayPal cannot be reached from now on. */
    abstract protected function goDown(): void;

    /** Whether PayPal says the webhooks are signed. */
    abstract protected function signWebhooks(bool $signed): void;

    protected static function account(string $secret = 'contract-secret'): PayPalAccount
    {
        return new PayPalAccount('contract-client', $secret, true, 'WH-CONTRACT');
    }

    public function testAnOrderIsMadeWithItsApprovalLinkAndAwaitsTheBuyer(): void
    {
        $api = $this->api();
        $order = $api->createOrder(self::account(), self::request('42'));

        self::assertNotSame('', $order->id);
        self::assertStringStartsWith('https://www.sandbox.paypal.com/', $order->approveUrl);
        self::assertSame(['status' => 'PAYER_ACTION_REQUIRED', 'capture' => null], $api->order(self::account(), $order->id), 'known to PayPal, not paid yet');
    }

    public function testAnApprovedOrderIsCapturedOnceForItsAmount(): void
    {
        $api = $this->api();
        $order = $api->createOrder(self::account(), self::request('43'));
        $this->approve($order->id);

        $capture = $api->captureOrder(self::account(), $order->id, 'capture-43');
        self::assertSame(['COMPLETED', '25.00', 'EUR', $order->id], [$capture->status, $capture->amount, $capture->currency, $capture->orderId]);
        self::assertSame($capture->id, $api->captureOrder(self::account(), $order->id, 'capture-43')->id, 'once per request id');
        self::assertEquals($capture, $api->capture(self::account(), $capture->id));
        self::assertEquals(['status' => 'COMPLETED', 'capture' => $capture], $api->order(self::account(), $order->id));
    }

    /** PLAN 1201: PayPal captures nothing the buyer has not approved; the tests' PayPal captured it anyway. */
    public function testAnOrderTheBuyerHasNotApprovedIsNotCaptured(): void
    {
        $api = $this->api();
        $order = $api->createOrder(self::account(), self::request('44'));

        try {
            $api->captureOrder(self::account(), $order->id, 'capture-44');
            self::fail('PayPal refuses to capture it.');
        } catch (PaymentProviderUnavailable) {
        }
        self::assertSame(['status' => 'PAYER_ACTION_REQUIRED', 'capture' => null], $api->order(self::account(), $order->id), 'still awaiting the buyer');
    }

    public function testARefundIsMadeOncePerRequestIdAndToldOf(): void
    {
        $api = $this->api();
        $order = $api->createOrder(self::account(), self::request('44'));
        $this->approve($order->id);
        $capture = $api->captureOrder(self::account(), $order->id, 'capture-44');

        $refund = $api->refundCapture(self::account(), $capture->id, 'refund-44', '10.00', 'EUR', 'Sorry');
        self::assertSame('COMPLETED', $refund->status);
        self::assertSame($refund->id, $api->refundCapture(self::account(), $capture->id, 'refund-44', '10.00', 'EUR', 'Sorry')->id, 'once per request id');
        self::assertSame([$refund->id], $api->refundsOf(self::account(), $order->id));
        $told = $api->refund(self::account(), $refund->id);
        self::assertSame([$refund->id, '10.00', 'EUR', $capture->id, 'refund-44'], [$told->id, $told->amount, $told->currency, $told->captureId, $told->customId]);
    }

    public function testARefundPayPalSaysNoToIsRefusedWithItsIssue(): void
    {
        $api = $this->api();
        $order = $api->createOrder(self::account(), self::request('45'));
        $this->approve($order->id);
        $capture = $api->captureOrder(self::account(), $order->id, 'capture-45');
        $this->refuseRefunds('REFUND_TIME_LIMIT_EXCEEDED');

        try {
            $api->refundCapture(self::account(), $capture->id, 'refund-45', '10.00', 'EUR', '');
            self::fail('refused');
        } catch (PayPalRefused $e) {
            self::assertSame([422, 'REFUND_TIME_LIMIT_EXCEEDED'], [$e->status, $e->issue]);
        }
    }

    public function testAnOrderPayPalDoesNotKnowIsNone(): void
    {
        self::assertNull($this->api()->order(self::account(), 'NOSUCHORDER'));
        self::assertSame([], $this->api()->refundsOf(self::account(), 'NOSUCHORDER'));
    }

    public function testWrongKeysAreUnavailable(): void
    {
        $this->api()->checkCredentials(self::account());

        $this->expectException(PaymentProviderUnavailable::class);
        $this->api()->checkCredentials(self::account('wrong'));
    }

    public function testNoAnswerIsUnavailable(): void
    {
        $this->goDown();

        $this->expectException(PaymentProviderUnavailable::class);
        $this->api()->createOrder(self::account(), self::request('46'));
    }

    public function testAWebhookIsVerifiedAsPayPalSays(): void
    {
        $notification = new PayPalNotification(['paypal-transmission-id' => 't-1', 'paypal-auth-algo' => 'SHA256withRSA'], '{"id":"WH-1","event_type":"PAYMENT.CAPTURE.COMPLETED"}');
        self::assertTrue($this->api()->verifyNotification(self::account(), $notification));

        $this->signWebhooks(false);
        self::assertFalse($this->api()->verifyNotification(self::account(), $notification));
    }

    private static function request(string $payment): PayPalOrderRequest
    {
        return new PayPalOrderRequest("order-{$payment}", "1{$payment}", $payment, 'Order 1' . $payment, '25.00', 'EUR', 'https://shop.example.org/return', 'https://shop.example.org/cancel');
    }
}

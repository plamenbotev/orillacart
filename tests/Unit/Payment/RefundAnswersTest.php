<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Extension\Payment\RefundRequest;
use OrillaCart\Extension\Payment\RefundResult;
use OrillaCart\Extension\Payment\RefundsPayments;
use OrillaCart\Extension\Settings;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Application\ProviderAnswer;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundMethod;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\TestPayGateway;
use PHPUnit\Framework\TestCase;

/**
 * What a provider answers to a refund, sorted in one place (PLAN 1077): a no is final, "still working on it" and
 * "not now" leave it waiting. A refund whose answer never came is looked up at the provider before it is sent again
 * after a day, and every hour (PLAN 1078); the hourly check reaches every refund in turn (PLAN 1081).
 */
final class RefundAnswersTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop(gateways: [new TestPayGateway(), self::refundsOnly()]);
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->paymentMethods->update('stripe', new SavePaymentMethod('Card', true, settings: ['secret_key' => 'sk_live_shop', 'webhook_secret' => 'whsec_shop']));
        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1']));
    }

    public function testTheAnswersSortAsTheProvidersMeanThem(): void
    {
        self::assertSame(ProviderAnswer::InFlight, ProviderAnswer::of(409));
        self::assertSame(ProviderAnswer::InFlight, ProviderAnswer::of(400, 'idempotency_key_in_use'));
        foreach ([401, 403, 408, 425, 429, 500, 503] as $status) {
            self::assertSame(ProviderAnswer::NotNow, ProviderAnswer::of($status), (string) $status);
        }
        foreach ([400, 402, 404, 422] as $status) {
            self::assertSame(ProviderAnswer::Refused, ProviderAnswer::of($status), (string) $status);
        }
    }

    /**
     * The id a refund is sent under carries the site's mark, as a payment's does: a copy of the shop on the same
     * PayPal account, whose refund 1 is another, never gets this shop's answer for its own refund.
     */
    public function testARefundIsSentUnderAnIdThatCarriesTheSitesMark(): void
    {
        $order = $this->paidWithPayPal();
        $this->shop->refunds->refund($order, new MakeRefund('3'), 7);

        $site = substr(hash('sha256', $this->shop->paymentUrls->notificationUrl('paypal')), 0, 12);
        self::assertSame(["orillacart-{$site}-refund-1"], array_keys($this->shop->payPalApi->refunds));
    }

    /**
     * An erased customer's refund keeps its reason while the provider may be asked for it again, in the same words as
     * the first time, and forgets it once it settles.
     */
    public function testAnErasedOrdersOpenRefundForgetsItsReasonOnceItSettles(): void
    {
        $at = new \DateTimeImmutable('2027-01-01 12:00:00');
        $refund = static fn(RefundMethod $method): Refund => new Refund(1, 1, 'paypal', $method, Money::of('3'), 'EUR', [], false, false, 'Ada asked', 7, $at);
        [$given, $done, $failed] = [$refund(RefundMethod::Manual), $refund(RefundMethod::Provider), $refund(RefundMethod::Provider)];
        foreach ([$given, $done, $failed] as $each) {
            $each->forgetWords();
        }
        self::assertSame(['', 'Ada asked', 'Ada asked'], [$given->reason(), $done->reason(), $failed->reason()]);

        $done->complete('R-1', $at);
        $failed->fail('No.', $at);

        self::assertSame(['', ''], [$done->reason(), $failed->reason()]);
    }

    /** A refund first sent before the ids carried the mark keeps the id it was sent with: it is never sent twice. */
    public function testARefundSentBeforeKeepsItsId(): void
    {
        $order = $this->paidWithPayPal();
        $payment = $this->shop->paymentRecords->ofOrder($order)[0];
        // As a refund saved before, with no id of its own kept: PayPal took it under the old id, and its answer was lost.
        $refund = new Refund($order, $payment->id(), 'paypal', RefundMethod::Provider, Money::of('3'), 'EUR', [], false, false, '', null, $this->shop->clock->now());
        $this->shop->transactions->run(fn() => $this->shop->refundRecords->save($refund));
        $this->shop->payPalApi->refunds['orillacart-refund-' . $refund->id()] = ['capture' => 'CAPTURE-PAYPAL-1', 'amount' => '3.00', 'currency' => 'EUR'];

        $this->shop->refunds->retry($refund->id(), 7);

        self::assertSame(['orillacart-refund-' . $refund->id()], array_keys($this->shop->payPalApi->refunds), 'PayPal refunded once');
        self::assertSame('done', $refund->status()->value);
    }

    /** F6: Stripe still working on the same idempotency key (409) did not refuse: the refund waits, and goes through. */
    public function testStripeStillWorkingOnTheRefundLeavesItWaitingNotFailed(): void
    {
        $order = $this->paidWithStripe();
        $this->shop->stripeApi->refuses = ['request' => 'POST /v1/refunds', 'code' => 'idempotency_key_in_use', 'message' => 'There is currently another in-progress request using this Idempotency Key.', 'status' => 409];

        try {
            $this->shop->refunds->refund($order, new MakeRefund('8'), 7);
            self::fail('not answered yet');
        } catch (PaymentRuleViolation $e) {
            self::assertSame('orillacart_refund_unanswered', $e->errorCode);
        }
        $waiting = $this->shop->refunds->forOrder($order)->refunds[0];
        self::assertSame('pending', $waiting->status, 'never failed for an answer that is not a no');

        $this->shop->stripeApi->refuses = null;
        self::assertSame('done', $this->shop->refunds->retry($waiting->id, 7)->refunds[0]->status);
        self::assertCount(1, $this->shop->stripeApi->refunds);
    }

    /** F6: the same for PayPal: 409 on the same request id is not a refusal. */
    public function testPayPalStillWorkingOnTheRefundLeavesItWaitingNotFailed(): void
    {
        $order = $this->paidWithPayPal();
        $this->shop->payPalApi->refuses = 'PREVIOUS_REQUEST_IN_PROGRESS';
        $this->shop->payPalApi->refusalStatus = 409;

        try {
            $this->shop->refunds->refund($order, new MakeRefund('8'), 7);
            self::fail('not answered yet');
        } catch (PaymentRuleViolation $e) {
            self::assertSame('orillacart_refund_unanswered', $e->errorCode);
        }
        self::assertSame('pending', $this->shop->refunds->forOrder($order)->refunds[0]->status);
    }

    /**
     * F7: Stripe made the refund but the answer was lost; the shop tries it again 25 hours later, when Stripe has
     * forgotten the idempotency key. It is looked up first, and recorded: Stripe refunds once.
     */
    public function testARefundTriedAgainAfterADayIsLookedUpNotMadeTwice(): void
    {
        $order = $this->paidWithStripe();
        $this->shop->stripeApi->answerLost = true;
        try {
            $this->shop->refunds->refund($order, new MakeRefund('8'), 7);
        } catch (PaymentRuleViolation) {
        }
        $this->shop->stripeApi->answerLost = false;
        $this->shop->clock->modify('+25 hours');

        $view = $this->shop->refunds->retry($this->shop->refunds->forOrder($order)->refunds[0]->id, 7);

        self::assertCount(1, $this->shop->stripeApi->refunds, 'Stripe refunded once');
        self::assertSame(['done', 're_1'], [$view->refunds[0]->status, $view->refunds[0]->providerReference]);
        self::assertSame('8', $this->shop->orders->order($order)->refundedTotal);
    }

    /** F7: the hourly check looks up a refund whose answer never came, and records the one the provider made. */
    public function testTheHourlyCheckFindsARefundWhoseAnswerWasLost(): void
    {
        foreach (['stripe' => $this->paidWithStripe(), 'paypal' => $this->paidWithPayPal()] as $gateway => $order) {
            $gateway === 'stripe' ? $this->shop->stripeApi->answerLost = true : $this->shop->payPalApi->answerLost = true;
            try {
                $this->shop->refunds->refund($order, new MakeRefund('8'), 7);
            } catch (PaymentRuleViolation) {
            }
            $this->shop->stripeApi->answerLost = $this->shop->payPalApi->answerLost = false;
        }
        self::assertSame(0, $this->shop->refunds->reconcile(), 'not before it waited a while');

        $this->shop->clock->modify('+16 minutes');
        self::assertSame(2, $this->shop->refunds->reconcile());

        foreach ($this->shop->refundRecords->refunds as $refund) {
            self::assertSame('done', $refund->status()->value, (string) $refund->gateway());
            self::assertSame('8', $this->shop->orders->order($refund->orderId())->refundedTotal);
        }
        self::assertCount(1, $this->shop->stripeApi->refunds);
        self::assertCount(1, $this->shop->payPalApi->refunds);
    }

    /** F7: a gateway that cannot look a refund up does not have one that waited a day sent again blindly. */
    public function testARefundOfAGatewayThatCannotLookItUpIsNotSentAgainAfterADay(): void
    {
        $order = $this->paidWithStripe();
        $payment = new Payment($order, 'refunds_only', Money::of('8'), 'EUR', $this->shop->clock->now());
        $payment->complete('TX-1', $this->shop->clock->now());
        $this->shop->transactions->run(fn() => $this->shop->paymentRecords->save($payment));
        $refund = new Refund($order, $payment->id(), 'refunds_only', RefundMethod::Provider, Money::of('1'), 'EUR', [], false, false, '', null, $this->shop->clock->now());
        $this->shop->transactions->run(fn() => $this->shop->refundRecords->save($refund));
        $this->shop->clock->modify('+25 hours');

        try {
            $this->shop->refunds->retry($refund->id(), 7);
            self::fail('it could refund twice');
        } catch (PaymentRuleViolation $e) {
            self::assertSame('orillacart_refund_too_old', $e->errorCode);
        }
        self::assertSame('pending', $refund->status()->value, 'it waits for the shop to give it up');
    }

    /**
     * F35: fifty refunds the hourly check cannot ask about (their gateway was switched off) no longer keep a newer
     * one from being checked: each taken goes behind the rest.
     */
    public function testRefundsThatCannotBeAskedAboutDoNotStarveTheOthers(): void
    {
        $stuck = $this->paidWithPayPal();
        for ($i = 0; $i < 50; ++$i) {
            $this->waiting($stuck, 'gone', accepted: "GONE-{$i}");
        }
        $order = $this->paidWithPayPal();
        $this->shop->payPalApi->refundStatus = 'PENDING';
        $this->shop->refunds->refund($order, new MakeRefund('8'), 7);
        $this->shop->payPalApi->refundStatus = 'COMPLETED';
        $this->shop->clock->modify('+16 minutes');

        self::assertSame(0, $this->shop->refunds->reconcile(), 'the fifty first');
        self::assertSame(1, $this->shop->refunds->reconcile(), 'then the newer one');
    }

    /** An add-on's gateway that gives money back, and cannot find a refund it made. */
    private static function refundsOnly(): PaymentGateway&RefundsPayments
    {
        return new class implements PaymentGateway, RefundsPayments {
            public function id(): string
            {
                return 'refunds_only';
            }

            public function defaultName(): string
            {
                return 'Refunds only';
            }

            public function settings(): array
            {
                return [];
            }

            public function notReady(Settings $settings, string $currency, int $decimals): ?string
            {
                return null;
            }

            public function start(PaymentSession $session, Settings $settings): PaymentStart
            {
                throw new \LogicException('Not started in these tests.');
            }

            public function refund(RefundRequest $request, Settings $settings): RefundResult
            {
                return RefundResult::done('R-' . $request->id);
            }
        };
    }

    private function paidWithStripe(): int
    {
        $placed = $this->place('stripe');
        $session = (string) array_key_last($this->shop->stripeApi->sessions);
        $this->shop->stripeApi->complete($session);
        $payment = $this->shop->paymentRecords->findByReference('stripe', $session);
        self::assertNotNull($payment);
        $this->shop->outcomes->returned('stripe', $this->shop->paymentUrls->query('stripe', $payment->id()) + ['session_id' => $session], false);
        self::assertSame('processing', $this->shop->orders->order($placed)->status);

        return $placed;
    }

    private function paidWithPayPal(): int
    {
        $placed = $this->place('paypal');
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-' . \count($this->shop->payPalApi->created), 'paypal'), false);
        self::assertSame('processing', $this->shop->orders->order($placed)->status);

        return $placed;
    }

    private function place(string $payment): int
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: $payment))->number;
    }

    /** A refund of the order's payment through another gateway, sent and waiting: unanswered, or accepted to finish later. */
    private function waiting(int $order, string $gateway, ?string $accepted = null): int
    {
        $payment = $this->shop->paymentRecords->ofOrder($order)[0];
        $refund = new Refund($order, $payment->id(), $gateway, RefundMethod::Provider, Money::of('1'), 'EUR', [], false, false, '', null, $this->shop->clock->now());
        if ($accepted !== null) {
            $refund->accept($accepted);
        }
        $this->shop->transactions->run(fn() => $this->shop->refundRecords->save($refund));

        return $refund->id();
    }
}

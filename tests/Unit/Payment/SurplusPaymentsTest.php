<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentThatPaid;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * A second payment that completed for an order already paid is surplus (PLAN 1076): the order's money is given
 * back from the payment that paid it, and giving the surplus back leaves the order as it is.
 */
final class SurplusPaymentsTest extends TestCase
{
    private TestShop $shop;
    private int $order;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->paymentMethods->update('stripe', new SavePaymentMethod('Card', true, settings: ['secret_key' => 'sk_live_shop', 'webhook_secret' => 'whsec_shop']));
        $owner = new CartOwner($this->shop->carts->add(new CartOwner(null), new AddToCart(20))->newToken);
        $this->order = $this->shop->checkout->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'stripe'))->number;
        $this->pay('cs_test_1');
        // A second payment of the order, left open by the customer and finished after the first.
        $second = new Payment($this->order, 'stripe', Money::of($this->shop->orders->order($this->order)->total), 'EUR', $this->shop->clock->now());
        $second->refer('cs_test_9');
        $this->shop->transactions->run(fn() => $this->shop->paymentRecords->save($second));
        $this->shop->stripeApi->sessions['cs_test_9'] = $this->shop->stripeApi->sessions['cs_test_1'];
        $this->shop->stripeApi->sessions['cs_test_9']['id'] = 'cs_test_9';
        $this->pay('cs_test_9');
        self::assertNotNull($this->shop->orders->order($this->order)->attention, 'paid twice: the shop is asked to give one back');
    }

    public function testTheOrdersMoneyIsGivenBackFromThePaymentThatPaidIt(): void
    {
        $this->shop->refunds->refund($this->order, new MakeRefund('8'), 7);

        $asked = array_values(array_filter($this->shop->stripeApi->requests, static fn(array $request): bool => $request['path'] === '/v1/refunds'));
        self::assertSame(['pi_1'], array_map(static fn(array $request): mixed => $request['params']['payment_intent'] ?? null, $asked), 'not the second payment\'s');
    }

    public function testGivingTheSurplusPaymentBackAtStripeLeavesTheOrderAsItIs(): void
    {
        $this->shop->outcomes->notified('stripe', $this->refundEvent('re_dash', 'pi_9', 800));

        $order = $this->shop->orders->order($this->order);
        self::assertSame(['processing', '0', '8'], [$order->status, $order->refundedTotal, $order->refundable], 'the order was paid once, and is as it was');
        self::assertStringContainsString('of a second payment of this order went back through Card (refund re_dash)', $order->notes[\count($order->notes) - 1]->text);
        self::assertSame([['external', 'done', '8', 're_dash']], array_map(static fn($refund): array => [$refund->method, $refund->status, (string) (int) $refund->amount, $refund->providerReference], $this->shop->refunds->forOrder($this->order)->refunds));

        $this->shop->outcomes->notified('stripe', $this->refundEvent('re_dash_2', 'pi_9', 100));
        self::assertStringContainsString('more than the 0 left of it', (string) $this->shop->orders->order($this->order)->attention, 'no more than the payment had');
    }

    public function testOnePaymentPaysTheOrder(): void
    {
        $payments = $this->shop->paymentRecords->ofOrder($this->order);
        $paid = $this->shop->orders->order($this->order);

        self::assertSame($payments[0], PaymentThatPaid::among($payments, true, $paid->transactionId));
        self::assertFalse(PaymentThatPaid::isSurplus($payments[0], $payments, true, $paid->transactionId));
        self::assertTrue(PaymentThatPaid::isSurplus($payments[1], $payments, true, $paid->transactionId));
        self::assertNull(PaymentThatPaid::among($payments, false, null), 'an unpaid order: none paid it');
        self::assertSame($payments[0], PaymentThatPaid::among($payments, true, null), 'no transaction named: the first that completed');
    }

    private function pay(string $session): void
    {
        $this->shop->stripeApi->complete($session);
        $payment = $this->shop->paymentRecords->findByReference('stripe', $session);
        self::assertNotNull($payment);
        $this->shop->outcomes->returned('stripe', $this->shop->paymentUrls->query('stripe', $payment->id()) + ['session_id' => $session], false);
    }

    private function refundEvent(string $id, string $intent, int $amount): Notification
    {
        $body = (string) json_encode(['id' => "evt_{$id}", 'object' => 'event', 'type' => 'refund.updated', 'data' => ['object' => ['id' => $id, 'object' => 'refund', 'status' => 'succeeded', 'amount' => $amount, 'currency' => 'eur', 'payment_intent' => $intent, 'metadata' => []]]]);
        $time = $this->shop->clock->now()->getTimestamp();

        return new Notification(['stripe-signature' => "t={$time},v1=" . hash_hmac('sha256', "{$time}.{$body}", 'whsec_shop')], $body);
    }
}

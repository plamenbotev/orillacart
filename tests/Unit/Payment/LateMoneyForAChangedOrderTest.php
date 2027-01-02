<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\GiftCards\Domain\GiftCardSettings;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Payment\PayPalNotifications;
use PHPUnit\Framework\TestCase;

/**
 * A payment pays the order as it stands when the money comes, not as it stood when the payment began: money for a
 * payment that had ended, arriving after the shop changed the order's items, pays it only when it still covers
 * what the order asks. Less is the shop's to look at, and nothing that being paid gives (a gift card) is given.
 */
final class LateMoneyForAChangedOrderTest extends TestCase
{
    private const int CARD = 30;

    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(self::CARD, 'Gift card');
        $this->shop->products->save(self::CARD, new SaveProduct('8', 'virtual'));
        $this->shop->giftCardSettings->save(new GiftCardSettings([self::CARD]));
        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1']));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true, 2));
    }

    public function testMoneyForLessThanTheOrderAsksNowDoesNotPayIt(): void
    {
        $number = $this->givenUpThenByTransfer();
        $edited = $this->shop->editing->edit($number, new EditOrderItems([new EditedItem(self::CARD, 1, unitPrice: '100', line: 0)], null), 7);
        self::assertSame(['on_hold', '100'], [$edited->status, $edited->total]);

        $this->payPalTook('8.00');

        $order = $this->shop->orders->order($number);
        self::assertNull($order->paidAt, 'the 8 that came do not pay an order of 100');
        self::assertSame('on_hold', $order->status);
        self::assertStringContainsString('not what the order asks now', (string) $order->attention);
        self::assertSame([], $this->shop->giftCardMail->sent, 'no card is made');
        self::assertSame([], $this->shop->giftCardRecords->boughtWith($number));
        self::assertSame(PaymentStatus::Cancelled, $this->shop->paymentRecords->findByReference('paypal', 'PAYPAL-1')?->status(), 'as for late money of another amount: the shop looks at the provider');
    }

    public function testMoneyForAnOrderThatDidNotChangePaysItAsBefore(): void
    {
        $number = $this->givenUpThenByTransfer();

        $this->payPalTook('8.00');

        $order = $this->shop->orders->order($number);
        self::assertNotNull($order->paidAt);
        self::assertSame(['8', null], [$order->refundable, $order->attention]);
        self::assertCount(1, $this->shop->giftCardMail->sent);
        self::assertSame(PaymentStatus::Completed, $this->shop->paymentRecords->findByReference('paypal', 'PAYPAL-1')?->status());
    }

    public function testMoneyForMoreThanTheOrderAsksNowPaysItAndTheShopGivesTheRestBack(): void
    {
        $number = $this->givenUpThenByTransfer();
        $this->shop->editing->edit($number, new EditOrderItems([new EditedItem(self::CARD, 1, unitPrice: '5', line: 0)], null), 7);

        $this->payPalTook('8.00');

        $order = $this->shop->orders->order($number);
        self::assertNotNull($order->paidAt);
        self::assertStringContainsString('The payment was 8 EUR, but the order totals 5 EUR', (string) $order->attention);
        $cards = $this->shop->giftCardRecords->boughtWith($number);
        self::assertCount(1, $cards);
        self::assertSame('5', (string) $cards[0]->balance(), 'the card is worth what the order sold it for');
    }

    public function testTheOrderRefusesToBePaidByLessThanItAsks(): void
    {
        $number = $this->givenUpThenByTransfer();

        try {
            $this->shop->orderPayments->markPaid($number, 'T-1', amount: '7.99');
            self::fail('Paid by less than it asks.');
        } catch (OrderRuleViolation $e) {
            self::assertSame('orillacart_order_payment_short', $e->errorCode);
        }

        self::assertNull($this->shop->orders->order($number)->paidAt);
        self::assertFalse($this->shop->orderPayments->paysInFull($number, Money::of('8'), 'USD'), 'nor does the amount in another currency');
        self::assertTrue($this->shop->orderPayments->paysInFull($number, Money::of('8'), 'EUR'));
    }

    /** An order whose customer gave up paying at PayPal and chose a bank transfer: on hold, which the shop may change. */
    private function givenUpThenByTransfer(): int
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(self::CARD))->newToken);
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'paypal'));
        $this->shop->payPalApi->orderStatus['PAYPAL-1'] = 'CREATED';
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), true);
        self::assertSame(PaymentStatus::Cancelled, $this->shop->paymentRecords->findByReference('paypal', 'PAYPAL-1')?->status());
        self::assertSame('on_hold', $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('bank_transfer'))->status);

        return $placed->number;
    }

    /** PayPal took the money of the payment the customer had given up, and says so. */
    private function payPalTook(string $amount): void
    {
        $this->shop->outcomes->notified('paypal', $this->notification($amount));
    }

    private function notification(string $amount): Notification
    {
        return PayPalNotifications::signed($this->shop, 'PAYMENT.CAPTURE.COMPLETED', [
            'id' => 'CAPTURE-PAYPAL-1',
            'status' => 'COMPLETED',
            'amount' => ['value' => $amount, 'currency_code' => 'EUR'],
            'supplementary_data' => ['related_ids' => ['order_id' => 'PAYPAL-1']],
        ]);
    }
}

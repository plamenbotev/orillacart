<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Extension\Payment\ClosesPayments;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PaymentFormStartTest extends TestCase
{
    private const array FIELDS = ['Zeta' => '15.00', 'alpha' => 'A & B', 'Empty' => ''];
    private int $started = 0;

    #[TestWith([false])]
    #[TestWith([true])]
    public function testTheReceiptKeepsTheSameOrderWhenTheFormWasNotSaved(bool $payLater): void
    {
        $gateway = self::createStub(ClosesPayments::class);
        $closed = [];
        $gateway->method('close')->willReturnCallback(static function (string $reference) use (&$closed): bool {
            $closed[] = $reference;

            return \count($closed) === 2;
        });
        $shop = $this->shop($gateway);
        $coupon = $shop->coupons->create(new SaveCoupon('', 'percent', '10', 'Sale', automatic: true));
        $shop->paymentForms->refuse = true;
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $order = $shop->placement->placeOrder($owner, $this->order($payLater ? 'bank_transfer' : 'form'));
        $receipt = ReadLink::value($order->receiptUrl, 'orillacart_order');
        self::assertNotNull($receipt);
        $placed = $payLater ? $shop->payNow->pay($receipt, new PayOrder('form')) : $order;

        self::assertNull($placed->redirectUrl);
        self::assertTrue($placed->paymentFormUnavailable);
        self::assertSame('pending_payment', $placed->status);
        self::assertSame($order->number, $placed->number);
        $receipt = ReadLink::value($placed->receiptUrl, 'orillacart_order');
        self::assertNotNull($receipt);
        self::assertSame(0, $shop->cartReads->cart($owner)->cart->items);
        $reference = $payLater ? 'REF-2' : 'REF-1';
        $first = $shop->paymentRecords->findByReference('form', $reference);
        self::assertNotNull($first);
        self::assertSame(PaymentStatus::Pending, $first->status());
        self::assertTrue($first->waitsWithoutForm());

        $shop->paymentForms->refuse = false;
        try {
            $shop->payNow->pay($receipt, new PayOrder('form'));
            self::fail('The provider has not closed the first attempt.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_earlier_payment_open', $e->errorCode);
        }
        self::assertSame(1, $this->started);
        self::assertSame(PaymentStatus::Pending, $first->status());
        $retry = $shop->payNow->pay($receipt, new PayOrder('form'));
        self::assertSame([$reference, $reference], $closed);
        self::assertSame(2, $this->started);
        self::assertSame(PaymentStatus::Cancelled, $first->status());
        self::assertFalse($first->waitsWithoutForm());
        self::assertFalse($retry->paymentFormUnavailable);
        self::assertSame($order->number, $retry->number);
        self::assertSame(self::FIELDS, $shop->paymentForms->at($retry->redirectUrl)?->fields);
        self::assertSame(2, $shop->stock->stock(StockItemRef::product(10))->available);
        self::assertSame(1, $shop->coupons->coupon($coupon->id)->uses);
    }

    public function testAnUnconfirmedFormCannotBeReplacedWhenTheProviderCannotCloseIt(): void
    {
        $shop = $this->shop(self::createStub(PaymentGateway::class));
        $shop->paymentForms->failure = new \RuntimeException('The cache is unavailable.');
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $placed = $shop->placement->placeOrder($owner, $this->order('form'));
        $shop->paymentForms->failure = null;
        $receipt = ReadLink::value($placed->receiptUrl, 'orillacart_order');
        self::assertNotNull($receipt);
        try {
            $shop->payNow->pay($receipt, new PayOrder('bank_transfer'));
            self::fail('The first payment may still take money.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_earlier_payment_open', $e->errorCode);
        }
        self::assertCount(1, $shop->paymentRecords->ofOrder($placed->number));
        self::assertSame('pending_payment', $shop->orders->order($placed->number)->status);
    }

    private function order(string $gateway): PlaceOrder
    {
        return new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: $gateway);
    }

    private function shop(PaymentGateway&\PHPUnit\Framework\MockObject\Stub $gateway): TestShop
    {
        $gateway->method('id')->willReturn('form');
        $gateway->method('defaultName')->willReturn('Card');
        $gateway->method('settings')->willReturn([]);
        $gateway->method('notReady')->willReturn(null);
        $gateway->method('start')->willReturnCallback(function (PaymentSession $session): PaymentStart {
            ++$this->started;

            return PaymentStart::post('https://pay.example/form', self::FIELDS, "REF-{$session->paymentId}");
        });
        $shop = new TestShop(gateways: [$gateway]);
        $shop->content->add(10, 'Guide');
        $shop->products->save(10, new SaveProduct('15', 'virtual'));
        $room = $shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        TestStock::set($shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 3)]));
        $shop->paymentMethods->update('form', new SavePaymentMethod('Card', true));
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));

        return $shop;
    }
}

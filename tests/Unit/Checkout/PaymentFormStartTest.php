<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PaymentFormStartTest extends TestCase
{
    private const array FIELDS = ['Zeta' => '15.00', 'alpha' => 'A & B', 'Empty' => ''];

    #[TestWith([false])]
    #[TestWith([true])]
    public function testAnOrderPlacedIsTakenBackAndCanBePlacedAgainWhenTheFormIsNotKept(bool $breaks): void
    {
        $shop = $this->shop();
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $this->lose($shop, $breaks);

        try {
            $shop->placement->placeOrder($owner, $this->order('form'));
            self::fail('The customer has no form to pay with.');
        } catch (PaymentProviderUnavailable $e) {
            self::assertStringNotContainsString('secret', $e->getMessage());
        }
        $lost = $shop->paymentRecords->findByReference('form', 'REF-1');
        self::assertSame(PaymentStatus::Failed, $lost?->status());
        self::assertSame('cancelled', $shop->orders->order($lost->orderId())->status);
        self::assertSame(3, $shop->stock->stock(StockItemRef::product(10))->available);
        self::assertSame(1, $shop->cartReads->cart($owner)->cart->items);
        self::assertStringNotContainsString('secret', serialize(array_column($shop->logger->records, 'message')));

        $this->keep($shop);
        $placed = $shop->placement->placeOrder($owner, $this->order('form'));
        self::assertSame(self::FIELDS, $shop->paymentForms->at($placed->redirectUrl)?->fields);
        self::assertSame(2, $shop->stock->stock(StockItemRef::product(10))->available);
    }

    #[TestWith(['form'])]
    #[TestWith(['bank_transfer'])]
    public function testAnOrderPaidLaterKeepsWaitingAndCanBePaidAnyWay(string $then): void
    {
        $shop = $this->shop();
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $order = $shop->placement->placeOrder($owner, $this->order('bank_transfer'));
        $receipt = ReadLink::value($order->receiptUrl, 'orillacart_order');
        self::assertNotNull($receipt);
        $this->lose($shop, false);
        try {
            $shop->payNow->pay($receipt, new PayOrder('form'));
            self::fail('The customer has no form to pay with.');
        } catch (PaymentProviderUnavailable) {
            self::assertTrue($shop->orders->order($order->number)->payable);
        }

        // The gateway cannot close a payment, as none of a script can: the customer is not held up by the lost one.
        $this->keep($shop);
        $paid = $shop->payNow->pay($receipt, new PayOrder($then));
        self::assertSame($order->number, $paid->number);
        self::assertSame($then === 'form', $paid->redirectUrl !== null);
        self::assertSame(2, $shop->stock->stock(StockItemRef::product(10))->available);
    }

    private function lose(TestShop $shop, bool $breaks): void
    {
        $shop->paymentForms->refuse = !$breaks;
        $shop->paymentForms->failure = $breaks ? new \RuntimeException('The cache refused: secret') : null;
    }

    private function keep(TestShop $shop): void
    {
        $shop->paymentForms->refuse = false;
        $shop->paymentForms->failure = null;
    }

    private function order(string $gateway): PlaceOrder
    {
        return new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: $gateway);
    }

    private function shop(): TestShop
    {
        $gateway = self::createStub(PaymentGateway::class);
        $gateway->method('id')->willReturn('form');
        $gateway->method('defaultName')->willReturn('Card');
        $gateway->method('settings')->willReturn([]);
        $gateway->method('notReady')->willReturn(null);
        $gateway->method('start')->willReturnCallback(static fn(PaymentSession $session): PaymentStart => PaymentStart::post('https://pay.example/form', self::FIELDS, "REF-{$session->paymentId}"));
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

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\GiftCards\Domain\GiftCardSettings;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\TestPayGateway;
use PHPUnit\Framework\TestCase;

/** What an add-on's gateway says was paid is taken only when it says how much, and in what. */
final class AddOnPaymentTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop(gateways: [new TestPayGateway()]);
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->paymentMethods->update(TestPayGateway::ID, new SavePaymentMethod('Test Pay', true, settings: ['api_key' => 'key']));
    }

    public function testAPaymentInTheOrdersCurrencyPaysTheOrder(): void
    {
        $placed = $this->place();

        $this->back(['amount' => '8.00', 'currency' => 'EUR']);

        self::assertSame('processing', $this->shop->orders->order($placed->number)->status);
    }

    public function testAPaymentThatDoesNotSayItsCurrencyWaitsForTheShop(): void
    {
        $placed = $this->place();

        $this->back(['amount' => '8.00', 'currency' => 'none']);

        $order = $this->shop->orders->order($placed->number);
        self::assertNull($order->paidAt, '8 of what the provider did not say is not the order\'s 8 EUR');
        self::assertSame('on_hold', $order->status);
    }

    public function testAPaymentInAnotherCurrencyWaitsForTheShop(): void
    {
        $placed = $this->place();

        $this->back(['amount' => '8.00', 'currency' => 'HUF']);

        self::assertNull($this->shop->orders->order($placed->number)->paidAt);
    }

    /**
     * An order with a gift card in it, paid through an add-on's gateway, makes the card only for the money the
     * gateway says came: all of it, in the order's currency. A gateway that says so falsely is believed, as for any
     * order; it is the owner's to choose which gateways take payments (PLAN 951).
     */
    public function testAGiftCardIsMadeOnlyWhenTheGatewaySaysAllTheMoneyCame(): void
    {
        $this->shop->content->add(30, 'Gift card');
        $this->shop->products->save(30, new SaveProduct('50', 'virtual'));
        $this->shop->giftCardSettings->save(new GiftCardSettings([30]));

        foreach ([['amount' => '50.00', 'currency' => 'none'], ['amount' => '5.00', 'currency' => 'EUR'], ['currency' => 'EUR']] as $query) {
            $placed = $this->place(30);
            $this->back($query, $placed);
            self::assertNull($this->shop->orders->order($placed->number)->paidAt, (string) json_encode($query));
            self::assertSame([], $this->shop->giftCardMail->sent, (string) json_encode($query));
        }

        $placed = $this->place(30);
        $this->back(['amount' => '50.00', 'currency' => 'EUR'], $placed);
        self::assertNotNull($this->shop->orders->order($placed->number)->paidAt);
        self::assertCount(1, $this->shop->giftCardMail->sent);
    }

    /** @param array<string, string> $query */
    private function back(array $query, ?PlacedOrderView $placed = null): void
    {
        // The provider's reference, as the customer was sent to pay it.
        parse_str((string) parse_url($placed->redirectUrl ?? '?ref=REF-1', PHP_URL_QUERY), $sent);
        $reference = \is_string($sent['ref'] ?? null) ? $sent['ref'] : '';
        $payment = $this->shop->paymentRecords->findByReference(TestPayGateway::ID, $reference);
        self::assertNotNull($payment);
        $this->shop->outcomes->returned(TestPayGateway::ID, ['ref' => $reference] + $query + $this->shop->paymentUrls->query(TestPayGateway::ID, $payment->id()), false);
    }

    private function place(int $product = 20): PlacedOrderView
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart($product))->newToken);

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: TestPayGateway::ID));
    }
}

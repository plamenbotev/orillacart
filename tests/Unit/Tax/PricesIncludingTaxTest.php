<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Customers\Application\AddressBook;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * Prices entered including tax: every customer pays them as entered, and the tax in them is their own
 * country's; a customer who owes no tax pays them less the shop's.
 */
final class PricesIncludingTaxTest extends TestCase
{
    private TestShop $shop;
    private CartOwner $owner;

    protected function setUp(): void
    {
        // A shop in Bulgaria, charging each EU country its own rate.
        $this->shop = new TestShop();
        $vat = $this->shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('BG', null, '20', 'VAT'));
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('DE', null, '19', 'MwSt'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $vat, true));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('12', weight: '1'));
        $this->shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Everywhere', '6')]));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
    }

    public function testACustomerAtTheShopsRatePaysThePriceWithItsTaxInIt(): void
    {
        $summary = $this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails('BG'));

        self::assertTrue($summary->pricesIncludeTax);
        self::assertSame(['12', '6', '18'], [$summary->subtotal, $summary->shipping, $summary->total]);
        self::assertSame([['VAT', '2', '1', '3']], array_map(static fn($tax): array => [$tax->name, $tax->items, $tax->shipping, $tax->total], $summary->taxes));
        self::assertSame('6', $summary->shippingOptions[0]->total, 'shipping as entered, tax in it');
    }

    public function testWithoutAnAddressTheCartIsEstimatedAtTheShopsAddress(): void
    {
        $summary = $this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails());

        self::assertSame('BG', $summary->estimatedFor);
        self::assertSame(['12', '6', '18'], [$summary->subtotal, $summary->shipping, $summary->total], 'the price as entered, not less the tax in it');
        self::assertSame([['VAT', '3']], array_map(static fn($tax): array => [$tax->name, $tax->total], $summary->taxes));
        self::assertNull($this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails('BG'))->estimatedFor);
    }

    public function testACustomerWithASavedAddressIsEstimatedThere(): void
    {
        $id = $this->shop->accounts->add('ada@example.com');
        $this->shop->accounts->saveAddresses($id, new AddressBook()->remembering(new AddressData('Ada', 'Lovelace', '1 Unter den Linden', 'Berlin', '10117', 'DE', '+49 30 000000'), null));
        $this->shop->cartAdding->add(new CartOwner(null, $id), new AddToCart(10));

        $summary = $this->shop->checkoutSummary->summary(new CartOwner(null, $id), new CheckoutDetails());

        self::assertSame('DE', $summary->estimatedFor);
        self::assertSame([['MwSt', '1.92']], array_map(static fn($tax): array => [$tax->name, $tax->items], $summary->taxes));
    }

    public function testACustomerElsewhereInTheEuPaysTheSamePriceWithTheirRateInIt(): void
    {
        $summary = $this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails('DE'));

        self::assertSame('18', $summary->total);
        // 12 holds 1.9160 of 19 %, 6 holds 0.9580.
        self::assertSame([['MwSt', '1.92', '0.96']], array_map(static fn($tax): array => [$tax->name, $tax->items, $tax->shipping], $summary->taxes));
    }

    public function testACustomerWhoOwesNoTaxPaysThePriceLessTheShopsTax(): void
    {
        $summary = $this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails('US'));

        self::assertSame(['10', '5', '15', []], [$summary->subtotal, $summary->shipping, $summary->total, $summary->taxes]);
    }

    public function testTheOrderAndItsReceiptSayTheTaxIsIncluded(): void
    {
        $placed = $this->shop->placement->placeOrder($this->owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails('BG'))->shippingOption, payment: 'bank_transfer'));

        $order = $this->shop->orders->order($placed->number);
        self::assertSame([true, '18', '2'], [$order->pricesIncludeTax, $order->total, $order->itemsTax]);
        $html = $this->shop->templates->render('storefront/_order_totals.html.twig', ['order' => $order]);
        self::assertStringContainsString('Including VAT (20%)', $html);
    }

    public function testTheProvidersPageSaysTheTaxInsideTheAmountAndNeverAddsIt(): void
    {
        $this->shop->paymentMethods->update('stripe', new SavePaymentMethod('Card', true, settings: ['secret_key' => 'sk_live_shop', 'webhook_secret' => 'whsec_shop']));
        $this->pay('stripe');

        $sent = array_last($this->shop->stripeApi->requests)['params'] ?? [];
        self::assertSame(['submit' => ['message' => 'Including VAT (20%): 3.00 EUR']], $sent['custom_text'] ?? null);
        $lines = \is_array($sent['line_items'] ?? null) ? $sent['line_items'] : [];
        self::assertCount(2, $lines, 'the lamp and its shipping: no line for the tax');
    }

    public function testPayPalsPageSaysItToo(): void
    {
        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1']));
        $this->pay('paypal');

        self::assertSame('Order #1. Including VAT (20%): 3.00 EUR', array_last($this->shop->payPalApi->created)?->description);
    }

    public function testPricesBeforeTaxHaveNoSuchNote(): void
    {
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $this->shop->taxSettings->load()->defaultGroupId));
        $this->shop->paymentMethods->update('stripe', new SavePaymentMethod('Card', true, settings: ['secret_key' => 'sk_live_shop', 'webhook_secret' => 'whsec_shop']));
        $this->pay('stripe');

        $sent = array_last($this->shop->stripeApi->requests)['params'] ?? [];
        self::assertArrayNotHasKey('custom_text', $sent, 'the tax is a line of its own');
        self::assertCount(3, \is_array($sent['line_items'] ?? null) ? $sent['line_items'] : []);
    }

    private function pay(string $gateway): void
    {
        $this->shop->placement->placeOrder($this->owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails('BG'))->shippingOption, payment: $gateway));
    }

    public function testAFlatRateThatDoesNotDivideByTheRateIsChargedInCentsAndTheOrderAddsUp(): void
    {
        // 5 with 20 % in it is 4.1667 without: the customer not charged it pays 4.17, and the order's total is its parts'.
        $five = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Flat', '5')]))->rates[0]->id;

        $summary = $this->shop->checkoutSummary->summary($this->owner, new CheckoutDetails('GB', shippingOption: "rate:{$five}"));
        $option = array_values(array_filter($summary->shippingOptions, static fn($option): bool => $option->id === "rate:{$five}"))[0];
        self::assertSame(['4.17', '0', '4.17'], [$option->price, $option->tax, $option->total]);
        self::assertSame(['10', '4.17', '14.17'], [$summary->subtotal, $summary->shipping, $summary->total]);

        $placed = $this->shop->placement->placeOrder($this->owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Main St', 'London', 'SW1A 1AA', 'GB', '+44 20 0000 0000'), shippingOption: "rate:{$five}", payment: 'bank_transfer'));
        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['14.17', '4.17', '4.17'], [$order->total, $order->shippingTotal, $order->charges[0]->total]);
    }
}

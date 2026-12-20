<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveRange;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\LampShopCheckout;
use PHPUnit\Framework\TestCase;

/**
 * The checkout's summary of a cart: its taxes, its shipping and the ways to pay it shows.
 */
final class CheckoutSummaryTest extends TestCase
{
    use LampShopCheckout;

    public function testTheSummaryShowsTaxesShippingAndThePaymentMethodsOfTheCountry(): void
    {
        $owner = $this->cart([10, 2], [20, 1]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'));

        self::assertSame(['74.66', '14.93', '5', '1', '95.59', 'EUR'], [$summary->subtotal, $summary->itemsTax, $summary->shipping, $summary->shippingTax, $summary->total, $summary->currency]);
        self::assertSame([['VAT', '20', '14.93', '1', '15.93']], array_map(static fn($tax): array => [$tax->name, $tax->percent, $tax->items, $tax->shipping, $tax->total], $summary->taxes));
        self::assertSame([['rate:' . $this->courier, 'Courier', 'Bulgaria', '5', '1', '6']], array_map(static fn($option): array => [$option->id, $option->carrier, $option->name, $option->price, $option->tax, $option->total], $summary->shippingOptions));
        self::assertSame(['cash_on_delivery', 'bank_transfer', 'paypal'], array_map(static fn($method): string => $method->gateway, $summary->paymentMethods));
        self::assertSame('Pay the courier.', $summary->paymentMethods[0]->instructions);
        self::assertSame(['bank_transfer', 'paypal'], array_map(static fn($method): string => $method->gateway, $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('DE'))->paymentMethods));
    }

    public function testTheLinesShareTheTaxBilledSoTheyAddUpToIt(): void
    {
        foreach ([40, 41, 42] as $product) {
            $this->shop->content->add($product, "Pin {$product}");
            $this->shop->products->save($product, new SaveProduct('0.33', 'virtual'));
        }

        $summary = $this->shop->checkoutSummary->summary($this->cart([40, 1], [41, 1], [42, 1]), new CheckoutDetails('BG'));

        // 20 % of 0.99 is 0.198, billed as 0.20; each line's own 0.066 would round to 0.07, 0.21 in all.
        self::assertSame('0.2', $summary->itemsTax);
        self::assertSame(['0.07', '0.07', '0.06'], array_map(static fn($line): string => $line->tax, $summary->lines));
    }

    public function testTheSummarySaysHowMuchMoreShipsTheOrderFree(): void
    {
        $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Free over 100', '0', subtotal: new SaveRange('100'))]));
        $owner = $this->cart([10, 2], [20, 1]);

        self::assertSame('25.34', $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->freeShippingShort, 'the items before tax, 74.66, are 25.34 short');
        $owner = new CartOwner($this->shop->cartAdding->add($owner, new AddToCart(10))->newToken ?? $owner->token);
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->freeShippingShort, 'free now');
    }

    public function testWhenNoRateShipsTheOrderYetTheSummarySaysFromHowMuchOneWould(): void
    {
        $germany = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Germany', '9', regions: ['DE'], subtotal: new SaveRange('50'))]))->rates[0]->id;
        $owner = $this->cart([20, 1], [10, 1]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('DE'));
        self::assertSame([[], '50'], [$summary->shippingOptions, $summary->shipsFrom]);
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('FR'))->shipsFrom, 'no rate ships there at any value');
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->shipsFrom, 'a rate ships there now');

        $this->expectExceptionMessage('Delivery to this address needs an order of at least 50.00 EUR.');
        $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery', $germany, 'DE'));
    }
}

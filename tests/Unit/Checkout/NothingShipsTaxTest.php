<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An order that ships nothing goes to no address and keeps none: it is taxed where its buyer is billed, whatever
 * shipping address the request carries.
 */
final class NothingShipsTaxTest extends TestCase
{
    /** @return iterable<string, array{TaxBasis}> */
    public static function bases(): iterable
    {
        foreach (TaxBasis::cases() as $basis) {
            yield $basis->value => [$basis];
        }
    }

    #[DataProvider('bases')]
    public function testAShippingAddressSentWithAnOrderOfDownloadsDoesNotMoveItsTax(TaxBasis $basis): void
    {
        $shop = new TestShop();
        $shop->content->add(20, 'E-book');
        $shop->products->save(20, new SaveProduct('100', 'virtual', stockMode: 'always_available'));
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $vat = $shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $shop->taxGroups->addRate($vat, new SaveTaxRate('BG', null, '20', 'VAT'));
        $shop->taxSettings->save(new TaxSettings($basis, $vat));
        $billing = new AddressData('Eve', 'Mallory', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
        // A country the shop has no rate for.
        $elsewhere = new AddressData('Eve', 'Mallory', 'Hauptstr. 1', 'Berlin', '10115', 'DE', '+49 30 000000');
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);

        $order = $shop->orders->order($shop->placement->placeOrder($owner, new PlaceOrder('eve@example.com', $billing, $elsewhere, payment: 'bank_transfer'))->number);

        self::assertSame(['20', null], [(string) (float) $order->tax, $order->shippingAddress?->country], 'taxed where it is billed, the only address it keeps');
    }
}

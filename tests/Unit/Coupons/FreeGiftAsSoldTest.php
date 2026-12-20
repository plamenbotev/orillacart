<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Coupons;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * What a coupon gives free is its product as the shop sells it: one the shopper made dearer, by an option at a
 * price, is theirs to pay for, and the gift comes beside it.
 */
final class FreeGiftAsSoldTest extends TestCase
{
    public function testAGiftTheShopperMadeDearerIsNotTheOneGivenFree(): void
    {
        $shop = new TestShop();
        $shop->content->add(10, 'Lamp');
        $shop->products->save(10, new SaveProduct('100', 'virtual', stockMode: 'always_available'));
        $shop->content->add(30, 'Shade');
        $view = $shop->products->save(30, new SaveProduct('60', 'virtual', stockMode: 'always_available', attributes: [new SaveAttribute('Finish', [new SaveOption('Plain'), new SaveOption('Gold leaf', '140')])]));
        $gold = null;
        foreach ($view->attributes as $attribute) {
            foreach ($attribute->options as $option) {
                $gold = $option->name === 'Gold leaf' ? $option->id : $gold;
            }
        }
        self::assertNotNull($gold);
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $shop->coupons->create(new SaveCoupon('', 'free_gift', '0', 'A shade with a lamp', productIds: [10], automatic: true, getQuantity: 1, giftProductId: 30));
        // The shade in gold leaf, 200, then the lamp that earns a shade.
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(30, [$gold]))->newToken);
        $owner = new CartOwner($shop->cartAdding->add($owner, new AddToCart(10))->newToken ?? $owner->token);
        $shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG', null));

        $order = $shop->orders->order($shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'))->number);

        self::assertSame('300', (string) (float) $order->total, 'the lamp and the gold shade are paid');
        $given = array_values(array_filter($order->lines, static fn(OrderLineView $line): bool => $line->givenBy !== null));
        self::assertSame([['Shade', '60']], array_map(static fn(OrderLineView $line): array => [$line->name, (string) (float) $line->discount], $given), 'the gift is the plain shade');
    }
}

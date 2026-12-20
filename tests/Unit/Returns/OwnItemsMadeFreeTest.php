<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Returns;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\RequestReturn;
use OrillaCart\Returns\Application\Dto\ReturnItem;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\FreeItemsOnReturn;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An item a coupon made free is one it gave, whoever put it in the cart: the shop for the shopper, or the shopper
 * themselves before the items it comes with. The order says so either way, so the shop's policy for free items
 * holds when what they came with goes back.
 */
final class OwnItemsMadeFreeTest extends TestCase
{
    /** @return iterable<string, array{string, list<array{int, int}>, list<array{int, int}>}> */
    public static function carts(): iterable
    {
        yield 'a free gift' => ['free_gift', [[10, 1]], [[30, 1], [10, 1]]];
        yield 'buy one, get one free' => ['buy_get', [[10, 1]], [[10, 2]]];
    }

    /**
     * @param list<array{int, int}> $shopAdds    the cart when the shop adds what the coupon gives
     * @param list<array{int, int}> $shopperAdds the cart when the shopper put it there
     */
    #[DataProvider('carts')]
    public function testWhatTheShopperAddedThemselvesIsJudgedAsWhatTheShopAdds(string $kind, array $shopAdds, array $shopperAdds): void
    {
        foreach (FreeItemsOnReturn::cases() as $policy) {
            $outcomes = [];
            foreach ([$shopAdds, $shopperAdds] as $adds) {
                $shop = new TestShop();
                $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', returnDays: 30, freeItemsOnReturn: $policy));
                $shop->content->add(10, 'Lamp');
                $shop->products->save(10, new SaveProduct('100', weight: '2', stockMode: 'always_available'));
                $shop->content->add(30, 'Shade');
                $shop->products->save(30, new SaveProduct('60', weight: '1', stockMode: 'always_available'));
                $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
                $rate = $shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '5')]))->rates[0]->id;
                $shop->coupons->create($kind === 'free_gift'
                    ? new SaveCoupon('', 'free_gift', '0', 'A shade with a lamp', productIds: [10], automatic: true, getQuantity: 1, giftProductId: 30)
                    : new SaveCoupon('', 'buy_get', '100', 'Lamps: buy 1, get 1 free', productIds: [10], automatic: true, buyQuantity: 1, getQuantity: 1));
                $owner = new CartOwner(null);
                foreach ($adds as [$product, $quantity]) {
                    $owner = new CartOwner($shop->cartAdding->add($owner, new AddToCart($product, quantity: $quantity))->newToken ?? $owner->token);
                }
                $shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG', null));
                $number = $shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$rate}", payment: 'bank_transfer'))->number;
                $shop->orderPayments->markPaid($number, null);
                $shop->orders->changeStatus($number, new ChangeOrderStatus('shipped'), 7);
                $order = $shop->orders->order($number);
                self::assertSame('105', (string) (float) $order->total);
                self::assertCount(1, array_filter($order->lines, static fn(OrderLineView $line): bool => $line->givenBy !== null), 'one item is the coupon\'s');
                // The lamp that was paid for goes back; the free item would stay.
                $paid = array_key_first(array_filter($order->lines, static fn(OrderLineView $line): bool => $line->productId === 10 && $line->givenBy === null));
                self::assertNotNull($paid);
                try {
                    $outcomes[] = (string) (float) $shop->returns->request($shop->receipts->issue($number), new RequestReturn([new ReturnItem($paid, 1)], 'no_longer_needed'))->amount;
                } catch (RuleViolation $e) {
                    $outcomes[] = $e->getMessage();
                }
            }

            self::assertSame($outcomes[0], $outcomes[1], $policy->value);
        }
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * Items a coupon made free are its own: the next coupon on the same line takes its items from the rest. And the
 * order writes the shopper's own items made free as given by each coupon, whatever the coupon measures the order by.
 */
final class CouponsOnOneLineTest extends TestCase
{
    public function testAGiftAfterBuyGetOnTheSameLineIsAWholeItem(): void
    {
        $shop = $this->shop();
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy 2, get 1', automatic: true, combines: true, buyQuantity: 2, getQuantity: 1));
        $shop->coupons->create(new SaveCoupon('', 'free_gift', '0', 'A shade with a lamp', productIds: [10], automatic: true, combines: true, getQuantity: 1, giftProductId: 30));

        // Two lamps at 100 and two shades at 60: buy-get gives the cheapest (a shade), the gift the other shade.
        $order = $this->order($shop, [[10, 2], [30, 2]]);

        self::assertSame('205', (string) (float) $order->total, '320 less two whole shades, and 5 shipping');
        $given = array_values(array_filter($order->lines, static fn(OrderLineView $line): bool => $line->givenBy !== null));
        self::assertCount(2, $given, 'a shade written as given by each coupon');
        self::assertSame([30, 30], array_map(static fn(OrderLineView $line): int => $line->productId, $given));
        self::assertNotSame($given[0]->givenBy['code'] ?? null, $given[1]->givenBy['code'] ?? null);
    }

    public function testAnItemMadeFreeIsWrittenAsGivenWhenItsCouponNeedsAnOrderOfSomeSize(): void
    {
        $shop = $this->shop();
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy 1, get 1', productIds: [10], automatic: true, buyQuantity: 1, getQuantity: 1, minSubtotal: '150'));

        $order = $this->order($shop, [[10, 2]]);

        self::assertSame('105', (string) (float) $order->total);
        $given = array_values(array_filter($order->lines, static fn(OrderLineView $line): bool => $line->givenBy !== null));
        self::assertCount(1, $given, 'the free lamp is the coupon\'s, though written so the order holds 100 of lamps bought');
        self::assertSame(1, $given[0]->quantity);
    }

    public function testTwoCouponsThatMakeTheSameItemsFreeAreWrittenAsTheyWerePriced(): void
    {
        $shop = $this->shop();
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy 1, get 1', productIds: [10], automatic: true, combines: true, buyQuantity: 1, getQuantity: 1));
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Lamps again', productIds: [10], automatic: true, combines: true, buyQuantity: 1, getQuantity: 1));

        // The first makes two of four lamps free; the second, one of the two left. The second's lamp was one the
        // first counted as bought, and is written so to the first.
        $order = $this->order($shop, [[10, 4]]);

        $given = array_filter($order->lines, static fn(OrderLineView $line): bool => $line->givenBy !== null);
        self::assertSame(3, array_sum(array_map(static fn(OrderLineView $line): int => $line->quantity, $given)));
        self::assertCount(2, array_unique(array_map(static fn(OrderLineView $line): string => $line->givenBy['code'] ?? '', $given)));
    }

    public function testWhatBuyGetTookPartOfIsNotWrittenAsGiven(): void
    {
        $shop = $this->shop();
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '50', 'Buy 2, get 1 at half', automatic: true, combines: true, buyQuantity: 2, getQuantity: 1));
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy 1, get 1', productIds: [10], automatic: true, combines: true, buyQuantity: 1, getQuantity: 1, minSubtotal: '150'));

        // Half of one lamp is off first: what the second makes free of the line was paid for in part.
        $order = $this->order($shop, [[10, 4]]);

        self::assertSame([], array_values(array_filter($order->lines, static fn(OrderLineView $line): bool => $line->givenBy !== null)));
    }

    public function testAShareOffBeforeLeavesTheFreeItemWhole(): void
    {
        $shop = $this->shop();
        $shop->coupons->create(new SaveCoupon('', 'percent', '10', 'Ten off', automatic: true, combines: true));
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy a lamp, get a shade', productIds: [10], getProductIds: [30], automatic: true, combines: true, buyQuantity: 1, getQuantity: 1));

        // 10 off the lamp and the shade free costs what 10 % off both and the rest of the shade off does.
        $order = $this->order($shop, [[10, 1], [30, 1]]);

        self::assertSame('95', (string) (float) $order->total);
        self::assertSame([30], array_values(array_map(static fn(OrderLineView $line): int => $line->productId, array_filter($order->lines, static fn(OrderLineView $line): bool => $line->givenBy !== null))));
    }

    private function shop(): TestShop
    {
        $shop = new TestShop();
        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG'));
        $shop->content->add(10, 'Lamp');
        $shop->products->save(10, new SaveProduct('100', weight: '2', stockMode: 'always_available'));
        $shop->content->add(30, 'Shade');
        $shop->products->save(30, new SaveProduct('60', weight: '1', stockMode: 'always_available'));
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));

        return $shop;
    }

    /**
     * @param list<array{int, int}> $adds product and quantity
     */
    private function order(TestShop $shop, array $adds): OrderView
    {
        $rate = $shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '5')]))->rates[0]->id;
        $owner = new CartOwner(null);
        foreach ($adds as [$product, $quantity]) {
            $owner = new CartOwner($shop->cartAdding->add($owner, new AddToCart($product, quantity: $quantity))->newToken ?? $owner->token);
        }
        $summary = $shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG', null, "rate:{$rate}"));
        $number = $shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$rate}", payment: 'bank_transfer'))->number;
        $order = $shop->orders->order($number);
        self::assertSame((string) (float) $summary->total, (string) (float) $order->total, 'the order costs what the summary said');
        self::assertSame([], array_values(array_filter($shop->logger->records, static fn(array $record): bool => str_contains($record['message'], 'made free as the shopper added them'))), 'written as given, not kept as added');

        return $order;
    }
}

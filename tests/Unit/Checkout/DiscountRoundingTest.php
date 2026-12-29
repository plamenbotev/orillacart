<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Application\PriceShares;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Coupons\Application\Dto\AppliedDiscounts;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * Discounts are rounded to the currency's cents one after another: together they never take more than an item costs.
 */
final class DiscountRoundingTest extends TestCase
{
    public function testTwoDiscountsThatTakeAWholeItemOffTakeNoMoreThanItCosts(): void
    {
        $shop = new TestShop();
        $shop->content->add(20, 'E-book');
        $shop->products->save(20, new SaveProduct('9.95', 'virtual'));
        $shop->coupons->create(new SaveCoupon('', 'percent', '10', '10 % off', combines: true, automatic: true));
        $shop->coupons->create(new SaveCoupon('FREE', 'percent', '100', 'On the house', combines: true));
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);
        $shop->checkoutCodes->applyCoupon($owner, new CouponCode('FREE'));

        // 10 % of 9.95 is 0.995, rounded 1.00; 100 % of the 8.955 left would round to 8.96, a cent more than is left.
        $summary = $shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', billingCountry: 'BG'));
        self::assertSame(['9.95', '0'], [$summary->discount, $summary->total]);

        $placed = $shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000')));
        self::assertSame('0', $shop->orders->order($placed->number)->total);
    }

    public function testLinesThatCostTheSameTakeTheCentsLeftOverFromTheFirst(): void
    {
        $third = ['3.3334', '3.3333', '3.3333'];
        $coupon = new AppliedCoupon('TEN', '10 off', '10', false, $third);

        $coupons = PriceShares::roundedCoupons(new AppliedDiscounts([$coupon]), array_fill(0, 3, Money::of('20')), 2);
        self::assertSame(['3.34', '3.33', '3.33'], array_map(strval(...), $coupons[0]));

        $same = array_fill(0, 3, Money::of('20'));
        self::assertSame(['3.34', '3.33', '3.33'], array_map(strval(...), PriceShares::spread(Money::of('10'), $same, 2)));
        self::assertSame(['-3.34', '-3.33', '-3.33'], array_map(strval(...), PriceShares::spread(Money::zero()->subtract(Money::of('10')), $same, 2)));
        self::assertSame(['6.66', '6.67', '6.67'], array_map(strval(...), PriceShares::spread(Money::of('20'), $same, 2)), 'two cents left: the exact share of the first, 6.6666, lost the least');
        self::assertSame(['4', '3', '3'], array_map(strval(...), PriceShares::spread(Money::of('10'), $same, 0)), 'a currency without cents');
    }
}

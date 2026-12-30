<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Coupons;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Coupons\Application\Dto\DiscountItem;
use OrillaCart\Coupons\Application\Dto\DiscountRequest;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Coupons\Domain\CouponRedemption;
use OrillaCart\Coupons\Domain\CouponRuleViolation;
use OrillaCart\Customers\Application\Dto\SaveCustomerGroup;
use OrillaCart\Customers\Application\Dto\SetCustomerGroups;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SavePickupLocation;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use PHPUnit\Framework\TestCase;

final class CouponsAtCheckoutTest extends TestCase
{
    private TestShop $shop;
    private int $rate;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $vat = $this->shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('BG', null, '20', 'VAT'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $vat));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('40', weight: '1'));
        $this->shop->content->terms[10] = ['categories' => [5, 1], 'brands' => []];
        $this->shop->content->add(20, 'Shade');
        $this->shop->products->save(20, new SaveProduct('10', weight: '1'));
        $this->rate = $this->shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Bulgaria', '5', regions: ['BG'])]))->rates[0]->id;
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
    }

    public function testAPercentageComesOffBeforeTaxAndTheOrderKeepsIt(): void
    {
        $this->coupon('SPRING', 'percent', '10', description: 'Spring sale');
        $owner = $this->cart([10, 1], [20, 1]);

        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode(' spring '));
        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: "rate:{$this->rate}"));

        self::assertSame(['50', '5', '9', '5', '1', '60'], [$summary->subtotal, $summary->discount, $summary->itemsTax, $summary->shipping, $summary->shippingTax, $summary->total], 'tax is on 45');
        self::assertSame([['SPRING', 'Spring sale', '5', null]], array_map(static fn($coupon): array => [$coupon->code, $coupon->description, $coupon->amount, $coupon->refused], $summary->coupons));
        self::assertSame(['4', '1'], [$summary->lines[0]->discount, $summary->lines[1]->discount]);

        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['60', '5', 'SPRING', '4'], [$order->total, $order->discountTotal, $order->discounts[0]->code, $order->lines[0]->discount]);
        self::assertSame(1, $this->shop->coupons->coupon(1)->uses);
    }

    public function testACodeThatDoesNotHoldIsRefusedWithTheReason(): void
    {
        $this->coupon('BIG', 'order_amount', '10', minSubtotal: '100');
        $this->coupon('OLD', 'percent', '5', endsAt: '2020-01-01T00:00:00+00:00');
        $owner = $this->cart([10, 1]);

        foreach (['NOPE' => 'This code is not valid.', 'BIG' => 'This code needs an order of at least 100 EUR.', 'OLD' => 'This code has expired.'] as $code => $reason) {
            try {
                $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode($code));
                self::fail($code);
            } catch (CheckoutRuleViolation $e) {
                self::assertSame([$reason, 'orillacart_coupon_refused'], [$e->getMessage(), $e->errorCode]);
            }
        }
        self::assertSame([], $this->shop->checkoutSummary->summary($owner, new CheckoutDetails())->coupons, 'nothing was kept');
    }

    public function testACouponForACategoryLeavesTheOtherItemsAndAmountsNeverGoBelowNothing(): void
    {
        $this->coupon('LAMPS', 'item_amount', '50', categoryIds: [1]);
        $owner = $this->cart([10, 2], [20, 1]);

        $summary = $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('LAMPS'));

        self::assertSame(['80', '0'], [$summary->lines[0]->discount, $summary->lines[1]->discount], 'at most what the lamps cost; the parent category counts');
    }

    public function testCodesCombineOnlyWhenEachSaysSoAndFreeShippingZeroesTheRates(): void
    {
        $this->coupon('SHIP', 'free_shipping', '0', combines: true);
        $this->coupon('TEN', 'percent', '10', combines: true);
        $this->coupon('ALONE', 'order_amount', '5');
        $owner = $this->cart([10, 1]);

        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('SHIP'));
        $summary = $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('TEN'));
        self::assertSame(['4', '0'], [$summary->discount, $summary->shipping]);
        $this->expectExceptionMessage('This code cannot be used together with your other codes.');
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('ALONE'));
    }

    public function testAUsedUpCodeIsRefusedAndACancelledOrderGivesItsUseBack(): void
    {
        $this->coupon('ONCE', 'percent', '10', usageLimit: 1);
        $first = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($first, new CouponCode('ONCE'));
        $second = $this->cart([20, 1]);
        $this->shop->checkoutCodes->applyCoupon($second, new CouponCode('ONCE'));

        $placed = $this->shop->placement->placeOrder($first, $this->order());
        try {
            $this->shop->placement->placeOrder($second, $this->order());
            self::fail('used up');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('The code ONCE does not apply: This code has been used up. Remove it to order.', $e->getMessage());
        }

        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('cancelled'), 1);
        self::assertSame(0, $this->shop->coupons->coupon(1)->uses);
        self::assertSame('on_hold', $this->shop->placement->placeOrder($second, $this->order())->status);
    }

    public function testARefundedOrderKeepsItsUseOfTheCode(): void
    {
        $this->coupon('ONCE', 'percent', '10', usageLimit: 1);
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('ONCE'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        $this->shop->orderPayments->markPaidByShop($placed->number, '', 1);

        $this->shop->refunds->refund($placed->number, new MakeRefund($this->shop->orders->order($placed->number)->refundable), 1);

        self::assertSame(['refunded', 1], [$this->shop->orders->order($placed->number)->status, $this->shop->coupons->coupon(1)->uses]);
    }

    public function testPayNowOnAFailedOrderWhoseCodeWasUsedUpSinceIsRefused(): void
    {
        $placed = $this->failedWithACodeUsedUpSince();

        try {
            $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('bank_transfer'));
            self::fail('used up');
        } catch (CheckoutRuleViolation $e) {
            // The transaction that opened it again rolls back: it stays failed, as the database keeps it.
            self::assertSame(['orillacart_coupon_refused', 'The code ONCE no longer holds for this order: This code has been used up. Order again from the shop.'], [$e->errorCode, $e->getMessage()]);
        }
        self::assertSame(1, $this->shop->coupons->coupon(1)->uses);
    }

    public function testALatePaymentOfAFailedOrderCountsItsCodePastTheLimit(): void
    {
        $placed = $this->failedWithACodeUsedUpSince();

        self::assertNull($this->shop->orderPayments->paidAfterClosing($placed->number, 'TX-LATE'));

        self::assertSame(['processing', 2], [$this->shop->orders->order($placed->number)->status, $this->shop->coupons->coupon(1)->uses], 'the money came: its use counts');
    }

    public function testALatePaymentDoesNotGiveACustomerTheirOnceOnlyCodeTwice(): void
    {
        $this->coupon('ONCE', 'percent', '10', perCustomerLimit: 1);
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('ONCE'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        $this->shop->orderPayments->fail($placed->number, 'The payment failed.');
        // The same customer uses the code on another order, then pays the first late.
        $again = $this->cart([20, 1]);
        $this->shop->checkoutCodes->applyCoupon($again, new CouponCode('ONCE'));
        $this->shop->placement->placeOrder($again, $this->order());

        self::assertSame('the customer used the code ONCE, once a customer, on another order since', $this->shop->orderPayments->paidAfterClosing($placed->number, 'TX-LATE'), 'the order stays closed and the money goes back, saying why');
        self::assertSame(['failed', 1], [$this->shop->orders->order($placed->number)->status, $this->shop->coupons->coupon(1)->uses]);
    }

    public function testALatePaymentDoesNotGiveACustomerTheirFirstOrderCodeTwice(): void
    {
        $this->coupon('WELCOME', 'percent', '10', firstOrderOnly: true);
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('WELCOME'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        $this->shop->orderPayments->fail($placed->number, 'The payment failed.');
        // The first order closed, so the next is their first: it takes the code again. Then the first is paid late.
        $again = $this->cart([20, 1]);
        $this->shop->checkoutCodes->applyCoupon($again, new CouponCode('WELCOME'));
        $this->shop->placement->placeOrder($again, $this->order());

        self::assertSame('the customer ordered since, and the code WELCOME is for a first order only', $this->shop->orderPayments->paidAfterClosing($placed->number, 'TX-LATE'), 'the order stays closed and the money goes back, saying why');
        self::assertSame(['failed', 1], [$this->shop->orders->order($placed->number)->status, $this->shop->coupons->coupon(1)->uses]);
    }

    public function testOfTwoFirstOrdersPlacedAtOnceOnlyOneCountsAFirstOrderCode(): void
    {
        $this->coupon('WELCOME', 'percent', '10', firstOrderOnly: true);
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('WELCOME'));
        // Priced as a first order before the other was placed, counted after it.
        $priced = new AppliedCoupon('WELCOME', '', '4', false, [0 => '4']);
        $this->shop->placement->placeOrder($owner, $this->order());

        $this->expectException(CouponRuleViolation::class);
        $this->expectExceptionMessage('The code WELCOME is for a first order only. Remove it and try again.');
        $this->shop->transactions->run(fn() => $this->shop->discounts->redeem(999, [$priced], null, 'ada@example.com'));
    }

    public function testOfTwoFirstOrdersPlacedAtOnceWithDifferentCodesOnlyOneCountsItsCode(): void
    {
        $this->coupon('WELCOME', 'percent', '10', firstOrderOnly: true);
        $this->coupon('HELLO', 'percent', '5', firstOrderOnly: true);
        // The other order counted its WELCOME as this one waited for the lock: its use is committed, while the
        // order itself is still out of this one's sight.
        $this->shop->redemptions->save(new CouponRedemption(1, 998, null, 'ada@example.com', Money::of('4'), new \DateTimeImmutable()));
        $priced = new AppliedCoupon('HELLO', '', '2', false, [0 => '2']);

        $this->expectException(CouponRuleViolation::class);
        $this->expectExceptionMessage('The code HELLO is for a first order only. Remove it and try again.');
        $this->shop->transactions->run(fn() => $this->shop->discounts->redeem(999, [$priced], null, 'ada@example.com'));
    }

    public function testACodeForFirstOrdersOrOncePerCustomerKnowsTheCustomerByEmail(): void
    {
        $this->coupon('WELCOME', 'percent', '10', firstOrderOnly: true);
        $this->coupon('MINE', 'percent', '5', perCustomerLimit: 1);
        $this->shop->placement->placeOrder($this->cart([20, 1]), $this->order());

        foreach (['WELCOME' => 'This code is for a first order only.', 'MINE' => null] as $code => $reason) {
            $owner = $this->cart([10, 1]);
            $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode($code));
            try {
                $this->shop->placement->placeOrder($owner, $this->order());
                self::assertNull($reason, $code);
            } catch (CheckoutRuleViolation $e) {
                self::assertStringContainsString((string) $reason, $e->getMessage());
            }
        }
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('MINE'));
        $this->expectExceptionMessage('You have already used this code.');
        $this->shop->placement->placeOrder($owner, $this->order());
    }

    public function testACodeForACustomerGroupIsForItsCustomersLoggedIn(): void
    {
        [$ada, $trade] = $this->adaInTrade();
        $grace = $this->shop->accounts->add('grace@example.com', 'Grace');
        $this->shop->coupons->create(new SaveCoupon('TRADE', 'percent', '10', groupIds: [$trade]));

        self::assertSame(['TRADE' => 'This code is for certain customers only. Log in to use it if you are one of them.'], $this->refusedFor(null, 'TRADE', 'ada@example.com'), 'an email typed proves no group');
        self::assertSame(['TRADE' => 'This code is for certain customers only.'], $this->refusedFor($grace, 'TRADE'));
        self::assertSame([], $this->refusedFor($ada, 'TRADE'));

        $this->shop->customerGroups->delete($trade);
        self::assertSame(['TRADE'], array_keys($this->refusedFor($ada, 'TRADE')), 'a group deleted opens its coupon to nobody');
    }

    public function testAnAutomaticDiscountForACustomerGroupIsNotShownToOthers(): void
    {
        [$ada, $trade] = $this->adaInTrade();
        $this->shop->coupons->create(new SaveCoupon('TRADE', 'percent', '10', 'For the trade', automatic: true, groupIds: [$trade]));

        self::assertSame([], $this->shop->discounts->automaticForAnyone());
        self::assertSame([[], []], [$this->appliedFor(null), $this->appliedFor(null, 'ada@example.com')]);
        self::assertSame(['TRADE'], $this->appliedFor($ada));
    }

    public function testACustomerWhoLeftTheGroupKeepsTheDiscountOfAnOrderPaidLateButDoesNotPayAFailedOneAgain(): void
    {
        [$ada, $trade] = $this->adaInTrade();
        $this->shop->coupons->create(new SaveCoupon('TRADE', 'percent', '10', groupIds: [$trade]));
        $owner = new CartOwner($this->cart([10, 1])->token, $ada);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('TRADE'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        $this->shop->orderPayments->fail($placed->number, 'The payment failed.');
        $this->shop->customerGroups->setGroupsOf($ada, new SetCustomerGroups([]));

        try {
            $this->shop->transactions->run(fn() => $this->shop->discounts->reclaim($placed->number));
            self::fail('The code is no longer theirs to order with.');
        } catch (CouponRuleViolation $e) {
            self::assertStringContainsString('This code is for certain customers only.', $e->getMessage());
        }
        self::assertNull($this->shop->orderPayments->paidAfterClosing($placed->number, 'TX-LATE'), 'it was theirs when they ordered');
    }

    public function testAGroupLeftBeforeTheOrderIsSavedRefusesTheCode(): void
    {
        [$ada, $trade] = $this->adaInTrade();
        $this->shop->coupons->create(new SaveCoupon('TRADE', 'percent', '10', groupIds: [$trade]));
        $this->shop->customerGroups->setGroupsOf($ada, new SetCustomerGroups([]));

        $this->expectExceptionMessage('The code TRADE is for certain customers only. Remove it and try again.');
        $this->shop->transactions->run(fn() => $this->shop->discounts->redeem(999, [new AppliedCoupon('TRADE', '', '4', false, [0 => '4'])], $ada, 'ada@example.com'));
    }

    /** @return array{int, int} the customer and their group */
    private function adaInTrade(): array
    {
        $trade = $this->shop->customerGroups->create(new SaveCustomerGroup('Trade'))->id;
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $this->shop->customerGroups->setGroupsOf($ada, new SetCustomerGroups([$trade]));

        return [$ada, $trade];
    }

    /** @return array<string, string> why each code does not hold */
    private function refusedFor(?int $customer, string $code, ?string $email = null): array
    {
        return array_map(static fn(Text $why): string => (string) $why, $this->shop->discounts->apply([$code], $this->oneItemFor($customer, $email))->refused);
    }

    /** @return list<string> */
    private function appliedFor(?int $customer, ?string $email = null): array
    {
        return array_map(static fn(AppliedCoupon $coupon): string => $coupon->code, $this->shop->discounts->apply([], $this->oneItemFor($customer, $email))->coupons);
    }

    private function oneItemFor(?int $customer, ?string $email): DiscountRequest
    {
        return new DiscountRequest([new DiscountItem(10, 1, '40')], 'EUR', customerId: $customer, email: $email);
    }

    /** Design 62: a test order makes no customer of anyone, so the first real order still counts as the first. */
    public function testATestOrderLeavesTheFirstOrderCodeToTheFirstRealOrder(): void
    {
        $this->coupon('WELCOME', 'percent', '10', firstOrderOnly: true);
        $this->shop->manualOrders->create(new CreateOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(20, 1)], shippingOption: "rate:{$this->rate}", paid: true, test: true), 7);

        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('WELCOME'));

        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        self::assertSame('WELCOME', $this->shop->orders->order($placed->number)->discounts[0]->code ?? null, 'the first real order keeps its first-order code');
    }

    public function testEditingAnOrderOnHoldPricesItsCouponAgain(): void
    {
        $this->coupon('TEN', 'percent', '10');
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('TEN'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order());

        $edited = $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 2)], "rate:{$this->rate}"), 1);

        self::assertSame(['8', 'TEN'], [$edited->discountTotal, $edited->discounts[0]->code]);
        self::assertSame(1, $this->shop->coupons->coupon(1)->uses, 'still one use');
    }

    public function testEditingAFirstOrderKeepsItsFirstOrderCode(): void
    {
        $this->coupon('WELCOME', 'percent', '10', firstOrderOnly: true);
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('WELCOME'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order());

        $edited = $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 2)], "rate:{$this->rate}"), 1);

        self::assertSame(['8', 'WELCOME'], [$edited->discountTotal, $edited->discounts[0]->code ?? null], 'the order being edited is not an earlier order');
    }

    public function testAnAutomaticDiscountAppliesWhereItHoldsWithoutACode(): void
    {
        $discount = $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', '10 % off orders over 60', minSubtotal: '60', combines: true, automatic: true));
        self::assertStringStartsWith('AUTO-', $discount->code);

        $small = $this->cart([10, 1]);
        self::assertSame('0', $this->shop->checkoutSummary->summary($small, new CheckoutDetails())->discount, 'under 60');

        $large = $this->cart([10, 2]);
        $summary = $this->shop->checkoutSummary->summary($large, new CheckoutDetails());
        self::assertSame([['10 % off orders over 60', '8', true]], array_map(static fn($coupon): array => [$coupon->description, $coupon->amount, $coupon->automatic], $summary->coupons));
        try {
            $this->shop->checkoutCodes->applyCoupon($large, new CouponCode($discount->code));
            self::fail('its code is not for entering');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('This code is not valid.', $e->getMessage());
        }

        $this->coupon('TEN', 'order_amount', '10', combines: true);
        $this->shop->checkoutCodes->applyCoupon($large, new CouponCode('TEN'));
        $placed = $this->shop->placement->placeOrder($large, $this->order());
        $order = $this->shop->orders->order($placed->number);
        self::assertSame([[true, '8'], [false, '10']], array_map(static fn($used): array => [$used->automatic, $used->amount], $order->discounts), 'the code takes off what the automatic discount left');
        self::assertSame(1, $this->shop->coupons->coupon($discount->id)->uses);
    }

    public function testAnAutomaticDiscountGoesWithCodesAndACodeThatStandsAloneSaysWhy(): void
    {
        $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', '10 % off orders over 60', minSubtotal: '60', automatic: true));
        $this->coupon('TEN', 'order_amount', '10', combines: true);
        $this->coupon('ALONE', 'order_amount', '5');
        $cart = $this->cart([10, 2]);

        $this->shop->checkoutCodes->applyCoupon($cart, new CouponCode('TEN'));
        self::assertSame(['8', '10'], array_map(static fn($coupon): string => $coupon->amount, $this->shop->checkoutSummary->summary($cart, new CheckoutDetails())->coupons), 'an automatic discount that does not combine still goes with a code');

        $this->shop->checkoutCodes->removeCoupon($cart, 'TEN');
        try {
            $this->shop->checkoutCodes->applyCoupon($cart, new CouponCode('ALONE'));
            self::fail('a code that stands alone');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('This code cannot be combined with 10 % off orders over 60.', $e->getMessage());
        }
    }

    public function testALinkPutsOnlyACouponsCodeInTheCart(): void
    {
        $this->coupon('ПРОЛЕТ', 'order_amount', '10');
        $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', 'Always', automatic: true));
        $automatic = $this->shop->couponRecords->automaticCodes()[0];
        $cart = $this->cart([10, 1]);
        foreach (['NOPE', str_repeat('A', 60), 'a/b', '', $automatic] as $not) {
            $this->shop->checkoutCodes->offerCoupon($cart, $not);
        }
        self::assertSame([], $this->shop->cartReads->contents($cart)->coupons ?? null);

        $this->shop->checkoutCodes->offerCoupon($cart, ' пролет ');
        self::assertSame(['ПРОЛЕТ'], $this->shop->cartReads->contents($cart)->coupons ?? null);
    }

    public function testTheOrderSizeACodeNeedsIsWhatTheItemsCostBeforeDiscounts(): void
    {
        $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', '10 % off orders over 60', minSubtotal: '60', combines: true, automatic: true));
        $this->coupon('BIG', 'order_amount', '5', minSubtotal: '75', combines: true);
        $cart = $this->cart([10, 2]);

        $this->shop->checkoutCodes->applyCoupon($cart, new CouponCode('BIG'));

        self::assertSame(['8', '5'], array_map(static fn($coupon): string => $coupon->amount, $this->shop->checkoutSummary->summary($cart, new CheckoutDetails())->coupons), '80 of items, though 72 is left after the first discount');
    }

    public function testAPerCustomerLimitCountsTheAccountBeforeTheEmailIsKnown(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $this->coupon('ONCE', 'order_amount', '5', perCustomerLimit: 1);
        $first = $this->cart([10, 1]);
        $first = new CartOwner($first->token, $ada);
        $this->shop->checkoutCodes->applyCoupon($first, new CouponCode('ONCE'));
        $this->shop->placement->placeOrder($first, $this->order());

        $again = new CartOwner($this->cart([10, 1])->token, $ada);
        $this->expectExceptionMessage('You have already used this code.');
        $this->shop->checkoutCodes->applyCoupon($again, new CouponCode('ONCE'));
    }

    public function testBuyTwoGetOneFreeGivesTheCheapestItems(): void
    {
        $this->shop->coupons->create(new SaveCoupon('THREE', 'buy_get', '100', buyQuantity: 2, getQuantity: 1));

        $owner = $this->cart([10, 2], [20, 1]);
        $summary = $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('THREE'));
        self::assertSame(['0', '10'], [$summary->lines[0]->discount, $summary->lines[1]->discount], 'two lamps bought, the shade given');

        $owner = $this->cart([10, 3], [20, 3]);
        $summary = $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('THREE'));
        self::assertSame(['0', '20'], [$summary->lines[0]->discount, $summary->lines[1]->discount], 'two rounds: two lamps and a shade, then a lamp, a shade and a shade');

        $summary = $this->shop->checkoutCodes->applyCoupon($this->cart([10, 2]), new CouponCode('THREE'));
        self::assertCount(2, $summary->lines, 'two lamps: the shop adds the third, the one given');
        self::assertSame([true, 1, '40', '40'], [$summary->lines[1]->gift, $summary->lines[1]->quantity, $summary->lines[1]->total, $summary->lines[1]->discount]);
        self::assertSame('40', $summary->discount);

        self::assertCount(1, $this->shop->checkoutCodes->applyCoupon($this->cart([10, 3]), new CouponCode('THREE'))->lines, 'the third is the one given already');
        self::assertCount(2, $this->shop->checkoutCodes->applyCoupon($this->cart([10, 5]), new CouponCode('THREE'))->lines, 'five: a sixth given');
        self::assertCount(1, $this->shop->checkoutCodes->applyCoupon($this->cart([10, 4]), new CouponCode('THREE'))->lines, 'four: one round, a lamp short of the next');
    }

    public function testBuyGetAtAPriceLeavesTheItemsToTheShopper(): void
    {
        $this->shop->coupons->create(new SaveCoupon('HALF', 'buy_get', '50', buyQuantity: 2, getQuantity: 1));

        $this->expectExceptionMessage('This code needs 3 of the items it applies to: 2 to buy and 1 it gives.');
        $this->shop->checkoutCodes->applyCoupon($this->cart([10, 2]), new CouponCode('HALF'));
    }

    public function testBuyingSomeGivesTheOneProductItNamesFree(): void
    {
        $this->shop->coupons->create(new SaveCoupon('SHADE', 'buy_get', '100', productIds: [10], buyQuantity: 1, getQuantity: 1, getProductIds: [20]));

        $summary = $this->shop->checkoutCodes->applyCoupon($this->cart([10, 2]), new CouponCode('SHADE'));
        self::assertSame([true, 2, '20'], [$summary->lines[1]->gift, $summary->lines[1]->quantity, $summary->discount], 'a shade for each lamp');
        $summary = $this->shop->checkoutCodes->applyCoupon($this->cart([10, 2], [20, 1]), new CouponCode('SHADE'));
        self::assertSame([3, 1, '20'], [\count($summary->lines), $summary->lines[2]->quantity, $summary->discount], 'one shade the shopper chose, one added');
    }

    public function testItemsAddedAreLeftOutWhenTheCouponsDoNotGiveThemFree(): void
    {
        $this->shop->content->terms[20] = ['categories' => [7], 'brands' => []];
        $this->shop->coupons->create(new SaveCoupon('SHADE', 'buy_get', '100', productIds: [10], excludedCategoryIds: [7], buyQuantity: 1, getQuantity: 1, getProductIds: [20]));

        $summary = $this->shop->checkoutCodes->applyCoupon($this->cart([10, 1]), new CouponCode('SHADE'));
        self::assertSame([1, '0'], [\count($summary->lines), $summary->discount], 'the shade is left out of the code: not the shopper\'s to pay for');
    }

    public function testAnItemGivenIsAddedOnlyWhenThereIsStockForAll(): void
    {
        $room = $this->shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        TestStock::set($this->shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 2)]));
        $this->shop->coupons->create(new SaveCoupon('THREE', 'buy_get', '100', buyQuantity: 2, getQuantity: 1));

        self::assertCount(1, $this->shop->checkoutCodes->applyCoupon($this->cart([10, 2]), new CouponCode('THREE'))->lines, 'two in stock, both in the cart');
    }

    public function testBuyingSomeItemsGivesOthersAPercentageOff(): void
    {
        $this->shop->coupons->create(new SaveCoupon('SHADE', 'buy_get', '50', productIds: [10], buyQuantity: 1, getQuantity: 1, getProductIds: [20]));

        $summary = $this->shop->checkoutCodes->applyCoupon($this->cart([10, 2], [20, 3]), new CouponCode('SHADE'));
        self::assertSame(['0', '10'], [$summary->lines[0]->discount, $summary->lines[1]->discount], 'a shade at half price for each lamp');

        $this->expectExceptionMessage('Add the items this code gives off to your cart.');
        $this->shop->checkoutCodes->applyCoupon($this->cart([10, 1]), new CouponCode('SHADE'));
    }

    public function testTheItemsBuyGetGivesAreLeftOutAsAnyCouponLeavesThemOut(): void
    {
        $this->shop->content->terms[20] = ['categories' => [7], 'brands' => []];
        $this->shop->coupons->create(new SaveCoupon('SHADE', 'buy_get', '50', productIds: [10], excludedCategoryIds: [7], buyQuantity: 1, getQuantity: 1, getProductIds: [20]));

        $this->expectExceptionMessage('Add the items this code gives off to your cart.');
        $this->shop->checkoutCodes->applyCoupon($this->cart([10, 2], [20, 3]), new CouponCode('SHADE'));
    }

    public function testFreeShippingIsTheCheapestWayToShipUnlessTheCodeGivesEvery(): void
    {
        $express = $this->shop->carriers->create(new SaveCarrier('Express', rates: [new SaveShippingRate('Bulgaria', '15', regions: ['BG'])]))->rates[0]->id;
        $this->coupon('SHIP', 'free_shipping', '0');
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('SHIP'));

        self::assertSame('0', $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: "rate:{$this->rate}"))->shipping, 'the cheapest is free');
        self::assertSame('15', $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: "rate:{$express}"))->shipping, 'express still costs what it costs');

        $this->shop->coupons->create(new SaveCoupon('ALLSHIP', 'free_shipping', '0', freeShippingEveryRate: true));
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('ALLSHIP'));
        self::assertSame('0', $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: "rate:{$express}"))->shipping, 'unless the code gives every way');
    }

    public function testAFreePickupIsNoWayToShipForFreeShipping(): void
    {
        $this->shop->carriers->create(new SaveCarrier('Pickup', pickupLocations: [new SavePickupLocation('shop', 'The shop', 'Main St')]));
        $this->coupon('SHIP', 'free_shipping', '0');
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('SHIP'));

        self::assertSame('0', $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: "rate:{$this->rate}"))->shipping, 'delivery is free, though collecting costs nothing too');
    }

    public function testAGuestsFirstOrderDiscountThatWouldTakeTheOrderBelowTheMinimumIsLeftOutNotAnEndlessRefusal(): void
    {
        $settings = $this->shop->settings->load();
        $this->shop->settings->save(new StoreSettings($settings->currency, 2, $settings->weightUnit, $settings->dimensionUnit, 'BG', minimumOrder: Money::of('38')));
        $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', 'Welcome: 10 % off a first order', firstOrderOnly: true, automatic: true));
        $owner = $this->cart([10, 1]);

        $seen = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: "rate:{$this->rate}"));
        self::assertSame(['0', null], [$seen->discount, $seen->minimumShort], '40, above the minimum of 38');
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer', expectedTotal: $seen->total));
        self::assertSame($seen->total, $this->shop->orders->order($placed->number)->total, 'at what she saw: 10 % off would leave 36, below the minimum');
    }

    public function testAFreeGiftIsAddedOnceTheOrderHoldsAndTheOrderKeepsIt(): void
    {
        $this->shop->coupons->create(new SaveCoupon('', 'free_gift', '0', 'A shade with orders over 50', minSubtotal: '50', combines: true, automatic: true, getQuantity: 1, giftProductId: 20));

        $small = $this->shop->checkoutSummary->summary($this->cart([10, 1]), new CheckoutDetails('BG'));
        self::assertCount(1, $small->lines, 'under 50');

        $owner = $this->cart([10, 2]);
        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: "rate:{$this->rate}"));
        self::assertSame([['Lamp', 2, '80', '0', false], ['Shade', 1, '10', '10', true]], array_map(static fn($line): array => [$line->name, $line->quantity, $line->total, $line->discount, $line->gift], $summary->lines));
        self::assertSame(['90', '10', '16', '102'], [$summary->subtotal, $summary->discount, $summary->itemsTax, $summary->total], 'the gift costs nothing, and nothing in tax');
        self::assertSame([['A shade with orders over 50', '10']], array_map(static fn($coupon): array => [$coupon->description, $coupon->amount], $summary->coupons));

        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        $order = $this->shop->orders->order($placed->number);
        self::assertSame([['Lamp', '0'], ['Shade', '10']], array_map(static fn($line): array => [$line->name, $line->discount], $order->lines));
        self::assertSame('102', $order->total);

        $own = $this->shop->checkoutSummary->summary($this->cart([10, 2], [20, 2]), new CheckoutDetails('BG'));
        self::assertSame([['Lamp', 2, '0'], ['Shade', 2, '10']], array_map(static fn($line): array => [$line->name, $line->quantity, $line->discount], $own->lines), 'a shade in the cart is made free, none added; the gift does not count towards the order');
    }

    public function testAFreeGiftNamesItsProduct(): void
    {
        $this->expectException(CouponRuleViolation::class);
        $this->shop->coupons->create(new SaveCoupon('GIFT', 'free_gift', '0', getQuantity: 1));
    }

    public function testAnAutomaticDiscountNeedsADescription(): void
    {
        $this->expectException(CouponRuleViolation::class);
        $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', automatic: true));
    }

    public function testTheShopCannotGiveTwoCouponsOneCode(): void
    {
        $this->coupon('SPRING', 'percent', '10');
        $this->expectException(CouponRuleViolation::class);
        $this->coupon('spring', 'percent', '20');
    }

    public function testACartHoldsUpToTenCodesAndAnEleventhIsRefused(): void
    {
        $owner = $this->cart([10, 1]);
        for ($i = 1; $i <= Discounts::MAX_CODES; ++$i) {
            $this->coupon("C{$i}", 'order_amount', '1', combines: true);
            $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode("C{$i}"));
        }
        $this->coupon('C11', 'order_amount', '1', combines: true);

        $this->expectExceptionMessage('An order takes up to 10 codes.');
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('C11'));
    }

    public function testAFirstOrderDiscountWaitsForTheEmailSoAReturningGuestOrdersWhatTheySaw(): void
    {
        $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', 'Welcome: 10 % off a first order', firstOrderOnly: true, automatic: true));
        $first = $this->cart([10, 1]);
        $seen = $this->shop->checkoutSummary->summary($first, new CheckoutDetails('BG', shippingOption: "rate:{$this->rate}"));
        self::assertSame('0', $seen->discount, 'not before the email says who it is');

        $placed = $this->shop->placement->placeOrder($first, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer', expectedTotal: $seen->total));
        self::assertNotSame($seen->total, $this->shop->orders->order($placed->number)->total, 'her first order: less than she saw, which goes through');

        $again = $this->cart([10, 1]);
        $seen = $this->shop->checkoutSummary->summary($again, new CheckoutDetails('BG', shippingOption: "rate:{$this->rate}"));
        $placed = $this->shop->placement->placeOrder($again, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer', expectedTotal: $seen->total));
        self::assertSame($seen->total, $this->shop->orders->order($placed->number)->total, 'coming back, she orders at what she saw, not a "total changed" loop');
    }

    public function testAPlusAddressIsTheSameGuestForTheLimitsPerCustomer(): void
    {
        $this->coupon('WELCOME', 'percent', '10', firstOrderOnly: true);
        $this->coupon('ONCE', 'percent', '5', perCustomerLimit: 1);
        $first = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($first, new CouponCode('ONCE'));
        $this->shop->placement->placeOrder($first, $this->order());

        foreach (['WELCOME' => 'This code is for a first order only.', 'ONCE' => 'You have already used this code.'] as $code => $reason) {
            $owner = $this->cart([10, 1]);
            $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode($code));
            try {
                $this->shop->placement->placeOrder($owner, new PlaceOrder('Ada+again@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer'));
                self::fail("{$code} again");
            } catch (CheckoutRuleViolation $e) {
                self::assertSame("The code {$code} does not apply: {$reason} Remove it to order.", $e->getMessage());
            }
        }
    }

    private function failedWithACodeUsedUpSince(): \OrillaCart\Checkout\Application\Dto\PlacedOrderView
    {
        $this->coupon('ONCE', 'percent', '10', usageLimit: 1);
        $owner = $this->cart([10, 1]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('ONCE'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order());
        $this->shop->orderPayments->fail($placed->number, 'The payment failed.');
        self::assertSame(0, $this->shop->coupons->coupon(1)->uses);
        $other = $this->cart([20, 1]);
        $this->shop->checkoutCodes->applyCoupon($other, new CouponCode('ONCE'));
        $this->shop->placement->placeOrder($other, new PlaceOrder('grace@example.com', new AddressData('Grace', 'Hopper', '2 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0001'), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer'));
        self::assertSame(1, $this->shop->coupons->coupon(1)->uses);

        return $placed;
    }

    /**
     * @param list<int> $categoryIds
     */
    private function coupon(string $code, string $kind, string $amount, string $description = '', ?string $minSubtotal = null, ?string $endsAt = null, array $categoryIds = [], bool $combines = false, ?int $usageLimit = null, ?int $perCustomerLimit = null, bool $firstOrderOnly = false): void
    {
        $this->shop->coupons->create(new SaveCoupon($code, $kind, $amount, $description, minSubtotal: $minSubtotal, endsAt: $endsAt, categoryIds: $categoryIds, combines: $combines, usageLimit: $usageLimit, perCustomerLimit: $perCustomerLimit, firstOrderOnly: $firstOrderOnly));
    }

    /**
     * @param array{int, int} ...$lines
     */
    private function cart(array ...$lines): CartOwner
    {
        $owner = new CartOwner(null);
        foreach ($lines as [$product, $quantity]) {
            $owner = new CartOwner($this->shop->cartAdding->add($owner, new AddToCart($product, quantity: $quantity))->newToken ?? $owner->token);
        }

        return $owner;
    }

    private function order(): PlaceOrder
    {
        return new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer');
    }
}

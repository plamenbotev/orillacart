<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\QuoteOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Extension\Checkout\CheckoutField;
use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Geography\Domain\PostcodeFormat;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Ordering\Application\TestData;
use OrillaCart\Payment\Application\Dto\CreditRefund;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\AskedOutsideTransactions;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use PHPUnit\Framework\TestCase;

final class ManualOrdersTest extends TestCase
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
        $this->shop->products->save(10, new SaveProduct('30', weight: '2'));
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('10', 'virtual'));
        $room = $this->shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        TestStock::set($this->shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 5)]));
        $this->rate = $this->shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Bulgaria', '5', regions: ['BG'])]))->rates[0]->id;
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
    }

    /** PLAN 357: the shop's order (and the assistant's create_order) can answer the checkout's questions. */
    public function testTheShopsOrderCarriesTheCheckoutAnswersAndAdjustersPriceByThem(): void
    {
        $this->shop->extensions->fields[] = new CheckoutField('use_points', 'Use my points', CheckoutField::CHECKBOX, CheckoutField::ORDER);
        $this->shop->extensions->orderAdjusters[] = new class implements OrderAdjuster {
            public function id(): string
            {
                return 'points';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                return ($query->fields['use_points'] ?? null) === '1' ? [new Adjustment('Points', '-5.00', null, '500 points')] : [];
            }
        };
        $sofia = new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');

        $plain = $this->shop->manualOrders->quote(new QuoteOrder([new EditedItem(10, 2, unitPrice: '25')], 'BG'));
        $withPoints = $this->shop->manualOrders->quote(new QuoteOrder([new EditedItem(10, 2, unitPrice: '25')], 'BG', fields: ['use_points' => true]));
        self::assertSame('6', (string) Money::of($plain->total)->subtract(Money::of($withPoints->total)), '5 off and its VAT');

        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', $sofia, [new EditedItem(10, 2, unitPrice: '25')], shippingOption: 'rate:' . $this->rate, fields: ['use_points' => true]), 7);
        self::assertSame([['use_points', 'Yes']], array_map(static fn($field): array => [$field->id, $field->answer], $order->fields));
        self::assertSame('5', $order->discountTotal);
        self::assertSame(['points'], array_map(static fn($a): string => $a->source, $order->lines[0]->adjustments));
    }

    /** Priced before its transaction and in it, the add-ons asked once, before it, when it is made and when it is changed. */
    public function testAddOnsAreAskedBeforeTheOrdersTransaction(): void
    {
        $addOn = new AskedOutsideTransactions($this->shop->transactions);
        $this->shop->extensions->orderAdjusters[] = $addOn;
        $this->shop->extensions->fees[] = $addOn;
        $sofia = new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');

        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', $sofia, [new EditedItem(10, 2)], shippingOption: 'rate:' . $this->rate, payment: 'bank_transfer'), 7);

        self::assertSame('2', $order->discountTotal);
        self::assertSame(2, $addOn->asked);
        $edited = $this->shop->editing->edit($order->number, new EditOrderItems([new EditedItem(10, 3)], 'rate:' . $this->rate), 7);
        self::assertSame('2', $edited->discountTotal);
        self::assertSame(4, $addOn->asked);
        self::assertSame([], $this->shop->failures->since(0));
    }

    public function testTheShopPricesAnOrderBeforeTakingIt(): void
    {
        $quote = $this->shop->manualOrders->quote(new QuoteOrder([new EditedItem(10, 2, unitPrice: '25')], 'BG'));

        self::assertSame([['Lamp', 2, '25', '50']], array_map(static fn($line): array => [$line->name, $line->quantity, $line->unitPrice, $line->total], $quote->lines));
        self::assertSame(['rate:' . $this->rate], array_map(static fn($option): string => $option->id, $quote->shippingOptions));
        self::assertSame('rate:' . $this->rate, $quote->shippingOption, 'the first rate counts in the totals until one is chosen');
        // 50 + 10 VAT + 5 shipping + 1 VAT on shipping
        self::assertSame('66', $quote->total);
        self::assertSame(['bank_transfer'], array_map(static fn(PaymentOptionView $option): string => $option->gateway, $quote->paymentOptions));
    }

    public function testABusinessVatNumberTakesTheReverseChargeAsAtCheckout(): void
    {
        $vat = $this->shop->taxGroups->groups()[0]->id;
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('DE', null, '19', 'MwSt'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $vat, false, true));
        $this->shop->vies->known = ['DE123456789' => 'Muster GmbH'];

        $quote = $this->shop->manualOrders->quote(new QuoteOrder([new EditedItem(20, 1)], 'DE', vatNumber: 'DE 123 456 789'));
        self::assertSame([true, null, '10'], [$quote->reverseCharge, $quote->vatMessage, $quote->total]);
        $unknown = $this->shop->manualOrders->quote(new QuoteOrder([new EditedItem(20, 1)], 'DE', vatNumber: 'DE999999999'));
        self::assertSame([false, 'The EU does not know this VAT number, so VAT is charged.', '11.9'], [$unknown->reverseCharge, $unknown->vatMessage, $unknown->total]);

        $berlin = new AddressData('Max', 'Muster', 'Hauptstr. 1', 'Berlin', '10115', 'DE', '+49 30 000000');
        $order = $this->shop->manualOrders->create(new CreateOrder('einkauf@muster.de', $berlin, [new EditedItem(20, 1)], vatNumber: 'DE123456789'), 7);
        self::assertSame([true, 'DE123456789', '10'], [$order->reverseCharge, $order->vatNumber, $order->total]);

        // The lamp delivered in Sofia is a sale at home: VAT on it, the e-book still under the reverse charge.
        $sofia = new AddressData('Max', 'Muster', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
        $mixed = $this->shop->manualOrders->create(new CreateOrder('einkauf@muster.de', $berlin, [new EditedItem(10, 1), new EditedItem(20, 1)], $sofia, shippingOption: 'rate:' . $this->rate, vatNumber: 'DE123456789'), 7);
        self::assertSame([true, '6', '1'], [$mixed->reverseCharge, $mixed->itemsTax, $mixed->shippingTax]);
    }

    public function testTheShopsAutomaticDiscountsHoldForOrdersItTakes(): void
    {
        $discount = $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', '10 % off orders over 40', minSubtotal: '40', automatic: true));

        $quote = $this->shop->manualOrders->quote(new QuoteOrder([new EditedItem(10, 2, unitPrice: '25')], 'BG'));
        self::assertSame(['5', '10 % off orders over 40'], [$quote->discount, $quote->discounts[0]->description ?? null]);
        // 45 + 9 VAT + 5 shipping + 1 VAT on shipping
        self::assertSame('60', $quote->total);

        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(10, 2, unitPrice: '25')], shippingOption: 'rate:' . $this->rate, payment: 'bank_transfer'), 7);

        self::assertSame(['60', '5'], [$order->total, $order->discountTotal]);
        self::assertSame(1, $this->shop->coupons->coupon($discount->id)->uses, 'its use is counted');
    }

    public function testAnUnpaidOrderWaitsOnHoldWithItsStockTaken(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(10, 2, unitPrice: '25')], shippingOption: 'rate:' . $this->rate, payment: 'bank_transfer'), 7);

        self::assertSame(['on_hold', 'Bank transfer', '66'], [$order->status, $order->paymentName, $order->total]);
        self::assertSame(3, $this->available());
        self::assertContains('Taken by the shop.', array_map(static fn($note): string => $note->text, $order->notes));
    }

    public function testTheCustomerIsEmailedOnlyWhenTheShopAsksAndTheShopNeverIs(): void
    {
        $quiet = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 1)], payment: 'bank_transfer'), 7);
        self::assertSame([], $this->shop->mail->summary(), 'nobody hears of it');

        $told = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 1)], payment: 'bank_transfer', emailCustomer: true), 7);
        self::assertSame(["ada@example.com: [Lamp Shop] We received your order #{$told->number}"], $this->shop->mail->summary(), 'the customer, not the shop that took it');
        self::assertSame('on_hold', $quiet->status);
    }

    /** Design 62: a test order takes no invoice number, no lifetime value, and is removed whole. */
    public function testATestOrderIsKeptOutOfTheBooksAndRemovedWithTheTestData(): void
    {
        $customerId = $this->shop->accounts->register('grace@example.com', 'secret12', 'Grace', 'Hopper');
        $sale = $this->shop->manualOrders->create(new CreateOrder('grace@example.com', self::address('BG'), [new EditedItem(20, 1)], customerId: $customerId, paid: true), 7);
        $test = $this->shop->manualOrders->create(new CreateOrder('grace@example.com', self::address('BG'), [new EditedItem(20, 2)], customerId: $customerId, paid: true, test: true), 7);

        self::assertFalse($sale->test);
        self::assertTrue($test->test);
        self::assertCount(1, $this->shop->invoiceRecords->ofOrder($sale->number), 'a sale takes its invoice');
        self::assertSame([], $this->shop->invoiceRecords->ofOrder($test->number), 'a test order takes no number of the series');
        self::assertSame(1, $this->shop->customers->customer($customerId)->lifetimeValue?->paidOrders, 'the test order is not counted');

        self::assertSame([$test->number], $this->shop->orders->testOrders());
        $removed = new TestData($this->shop->orders, $this->shop->accounts, $this->shop->customers)->remove();
        self::assertSame([1, 0], [$removed->orders, $removed->customers]);
        self::assertSame([], $this->shop->orders->testOrders());
        self::assertSame($sale->number, $this->shop->orders->order($sale->number)->number, 'the sale stays');

        try {
            $this->shop->orders->removeTest($sale->number);
            self::fail('a sale removed as test data');
        } catch (\OrillaCart\Ordering\Domain\OrderRuleViolation $e) {
            self::assertSame('orillacart_order_not_test', $e->errorCode);
        }
    }

    /** F9: a paid test order is never cancelled, yet removing it gives back the stock it holds; a shipped one's was sold. */
    public function testRemovingATestOrderGivesBackTheStockItHoldsWhateverItsPayment(): void
    {
        $lamp = [StockItemRef::product(10)];
        $paid = $this->shop->manualOrders->create(new CreateOrder('grace@example.com', self::address('BG'), [new EditedItem(10, 2)], shippingOption: "rate:{$this->rate}", paid: true, test: true), 7);
        $unpaid = $this->shop->manualOrders->create(new CreateOrder('grace@example.com', self::address('BG'), [new EditedItem(10, 1)], shippingOption: "rate:{$this->rate}", test: true), 7);
        $shipped = $this->shop->manualOrders->create(new CreateOrder('grace@example.com', self::address('BG'), [new EditedItem(10, 1)], shippingOption: "rate:{$this->rate}", paid: true, test: true), 7);
        $this->shop->orders->changeStatus($shipped->number, new \OrillaCart\Ordering\Application\Dto\ChangeOrderStatus('shipped'), 7);
        self::assertSame(['processing', 1], [$paid->status, $this->shop->stock->available($lamp)]);

        $this->shop->orders->removeTest($paid->number);
        self::assertSame(3, $this->shop->stock->available($lamp), 'paid, its two came back');
        $this->shop->orders->removeTest($unpaid->number);
        self::assertSame(4, $this->shop->stock->available($lamp), 'unpaid, cancelled: its one came back');
        $this->shop->orders->removeTest($shipped->number);
        self::assertSame(4, $this->shop->stock->available($lamp), 'shipped: sold, it left the shop');
    }

    /** Review OC-004: a test order gives nothing to spend, as it issues no gift card (design 62). */
    public function testATestOrderIsNotRefundedAsStoreCredit(): void
    {
        $customerId = $this->shop->accounts->register('grace@example.com', 'secret12', 'Grace', 'Hopper');
        $test = $this->shop->manualOrders->create(new CreateOrder('grace@example.com', self::address('BG'), [new EditedItem(20, 1)], customerId: $customerId, paid: true, test: true), 7);

        try {
            $this->shop->refunds->refund($test->number, new MakeRefund('4', storeCredit: true), 7);
            self::fail('a test order gave store credit');
        } catch (PaymentRuleViolation $e) {
            self::assertSame('orillacart_refund_test_credit', $e->errorCode);
        }
        self::assertSame('0', $this->shop->giftCards->storeCredit($customerId)->card->balance);
        self::assertSame([], $this->shop->refundRecords->ofOrder($test->number), 'nothing was recorded');

        $this->shop->refunds->refund($test->number, new MakeRefund('4', outside: true), 7);
        self::assertCount(1, $this->shop->refundRecords->ofOrder($test->number), 'given back outside the shop, it is recorded');
        self::assertSame('0', $this->shop->giftCards->storeCredit($customerId)->card->balance);
    }

    /** Review OC-005: a refunded test order goes with its refunds; credit it gave is taken back, or it stays. */
    public function testATestOrderWithRefundsIsRemovedOrToldBack(): void
    {
        $grace = $this->shop->accounts->register('grace@example.com', 'secret12', 'Grace', 'Hopper');
        $ada = $this->shop->customers->create(new \OrillaCart\Customers\Application\Dto\CreateCustomer('ada@shop.dev', 'Ada', 'Lovelace', test: true))->id;
        $paid = fn(int $customer, string $email): int => $this->shop->manualOrders->create(new CreateOrder($email, self::address('BG'), [new EditedItem(20, 1)], customerId: $customer, paid: true, test: true), 7)->number;
        $outside = $paid($grace, 'grace@example.com');
        $this->shop->refunds->refund($outside, new MakeRefund('4', outside: true), 7);
        // Credit as the shop gave it before OC-004: once unspent, once spent since.
        $kept = $paid($grace, 'grace@example.com');
        $this->shop->transactions->run(fn() => $this->shop->giftCards->refundAsCredit(CreditRefund::ofOrder($this->shop->orders->order($kept), Money::of('4'), 7)));
        $spent = $paid($ada, 'ada@shop.dev');
        $this->shop->transactions->run(fn() => $this->shop->giftCards->refundAsCredit(CreditRefund::ofOrder($this->shop->orders->order($spent), Money::of('4'), 7)));
        $card = $this->shop->giftCardRecords->storeCreditOf($ada);
        self::assertNotNull($card);
        $card->spend(Money::of('3'));
        $this->shop->transactions->run(fn() => $this->shop->giftCardRecords->save($card));

        $removed = new TestData($this->shop->orders, $this->shop->accounts, $this->shop->customers)->remove();

        self::assertSame([2, 0], [$removed->orders, $removed->customers], 'Ada, a test customer, stays with her order');
        self::assertSame([$spent], array_map(static fn($held): int => $held->number, $removed->held));
        self::assertStringContainsString('was spent since', (string) $removed->held[0]->reason);
        self::assertSame([], $this->shop->refundRecords->ofOrder($outside), 'the refund went with its order');
        self::assertSame('0', $this->shop->giftCards->storeCredit($grace)->card->balance, 'the credit nothing paid for was taken back');
        self::assertSame('1', $this->shop->giftCards->storeCredit($ada)->card->balance);
        self::assertSame([$spent], $this->shop->orders->testOrders());
        self::assertNotSame('cancelled', $this->shop->orders->order($spent)->status, 'the order that stays is not left cancelled');

        $again = new TestData($this->shop->orders, $this->shop->accounts, $this->shop->customers)->remove();
        self::assertSame([0, 0], [$again->orders, $again->customers]);
    }

    public function testATestCustomersOrdersAreTestOrders(): void
    {
        $made = $this->shop->customers->create(new \OrillaCart\Customers\Application\Dto\CreateCustomer('tester@shop.dev', 'Test', 'Buyer', test: true));
        self::assertTrue($made->test);
        $order = $this->shop->manualOrders->create(new CreateOrder('tester@shop.dev', self::address('BG'), [new EditedItem(20, 1)], customerId: $made->id), 7);
        self::assertTrue($order->test, 'an order of a test customer is a test order');

        $removed = new TestData($this->shop->orders, $this->shop->accounts, $this->shop->customers)->remove();
        self::assertSame([1, 1], [$removed->orders, $removed->customers]);
        self::assertNull($this->shop->accounts->find($made->id));
    }

    public function testATestAccountMadeStaffSinceStaysWithTheTestData(): void
    {
        $made = $this->shop->customers->create(new \OrillaCart\Customers\Application\Dto\CreateCustomer('editor@shop.dev', 'Test', 'Editor', test: true));
        $this->shop->accounts->staff[] = $made->id;

        $removed = new TestData($this->shop->orders, $this->shop->accounts, $this->shop->customers)->remove();
        self::assertSame(0, $removed->customers);
        self::assertNotNull($this->shop->accounts->find($made->id), 'no longer a customer, so not the test data\'s to remove');
    }

    public function testTheTestDataCountsOnlyTheAccountsRemovalTakes(): void
    {
        $kept = $this->shop->customers->create(new \OrillaCart\Customers\Application\Dto\CreateCustomer('editor@shop.dev', 'Test', 'Editor', test: true));
        $this->shop->customers->create(new \OrillaCart\Customers\Application\Dto\CreateCustomer('tester@shop.dev', 'Test', 'Buyer', test: true));
        $this->shop->accounts->staff[] = $kept->id;
        $data = new TestData($this->shop->orders, $this->shop->accounts, $this->shop->customers);

        self::assertSame(1, $data->count()->customers, 'the one given another job stays, so it is not counted');
        self::assertSame(1, $data->remove()->customers);
        self::assertSame(0, $data->count()->customers);
    }

    public function testNoOrderIsMadeOrPricedInTheNameOfAUserWhoIsNotTheShopsCustomer(): void
    {
        $staff = $this->shop->accounts->register('boss@shop.dev', 'secret12', 'Grace', 'Hopper');
        $this->shop->accounts->staff[] = $staff;

        foreach ([$staff, 987654] as $id) {
            try {
                $this->shop->manualOrders->create(new CreateOrder('boss@shop.dev', self::address('BG'), [new EditedItem(20, 1)], customerId: $id), 7);
                self::fail('an order made for a user who is not a customer');
            } catch (\OrillaCart\Customers\Domain\CustomerNotFound) {
            }
            try {
                $this->shop->manualOrders->quote(new \OrillaCart\Checkout\Application\Dto\QuoteOrder([new EditedItem(20, 1)], customerId: $id));
                self::fail('an order priced as a user who is not a customer');
            } catch (\OrillaCart\Customers\Domain\CustomerNotFound) {
            }
        }
        self::assertSame(0, $this->shop->orders->orders(new \OrillaCart\Ordering\Application\Dto\OrderQuery())->total);
    }

    public function testAnOrderIsAnonymisedByHandOnlyOnceSettledOrOldAndLeftAsItIsForAMonth(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 1)], payment: 'bank_transfer'), 7);
        $yearAgo = $this->shop->clock->now()->modify('-365 days');
        try {
            $this->shop->orders->anonymise($order->number, 7, $yearAgo);
            self::fail('an open order anonymised by hand');
        } catch (\OrillaCart\Ordering\Domain\OrderRuleViolation $e) {
            self::assertSame('orillacart_order_open', $e->errorCode);
        }
        $other = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 1)], payment: 'bank_transfer'), 7);
        $this->shop->orders->changeStatus($other->number, new \OrillaCart\Ordering\Application\Dto\ChangeOrderStatus('cancelled'), 7);
        try {
            $this->shop->orders->anonymise($other->number, 7, $yearAgo);
            self::fail('cancelled just now, and erased at once: the record of what was changed before would go');
        } catch (\OrillaCart\Ordering\Domain\OrderRuleViolation $e) {
            self::assertSame('orillacart_order_recent', $e->errorCode);
        }

        $this->shop->clock->modify('+31 days');
        self::assertTrue($this->shop->orders->anonymise($order->number, 7, $this->shop->clock->now()->modify('+1 day'))->anonymised, 'older than the history, and left as it is');
        self::assertTrue($this->shop->orders->anonymise($other->number, 7, $yearAgo)->anonymised, 'cancelled, and left as it is');
        self::assertTrue($this->shop->orders->anonymise($other->number, 7, $yearAgo)->anonymised, 'erased before: its own note does not stand in the way');
    }

    public function testAPrivacyRequestErasesAnOrderAtOnce(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 1)], payment: 'bank_transfer'), 7);

        self::assertTrue($this->shop->orders->anonymise($order->number, null)->anonymised);
    }

    public function testAPaidOrderStartsProcessing(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 1)], paid: true), 7);

        self::assertSame('processing', $order->status);
        self::assertNotNull($order->paidAt);
    }

    public function testAPostcodeLooksLikeItsCountrysAndIsKeptInCapitals(): void
    {
        $london = new AddressData('Ada', 'Lovelace', '10 Downing St', 'London', 'sw1a   2aa', 'GB', '+44 20 0000 0000');
        self::assertSame('SW1A 2AA', $this->shop->manualOrders->create(new CreateOrder('ada@example.com', $london, [new EditedItem(20, 1)]), 7)->billing->postcode);

        $this->expectException(CheckoutRuleViolation::class);
        $this->expectExceptionMessage('The postcode of the billing address is not one of Bulgaria, which look like 1000.');
        $this->shop->manualOrders->create(new CreateOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '10000', 'BG', '+359 2 000 0000'), [new EditedItem(20, 1)]), 7);
    }

    public function testTheShopMayTakeOrdersFromCountriesCustomersCannotOrderFrom(): void
    {
        $this->shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', sellTo: ['BG']));

        $order = $this->shop->manualOrders->create(new CreateOrder('max@example.com', self::address('DE'), [new EditedItem(20, 1)]), 7);

        self::assertSame(['on_hold', 'DE'], [$order->status, $order->billing->country]);
    }

    public function testNoRateToTheAddressIsNotAChoiceOfShipping(): void
    {
        try {
            $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('DE'), [new EditedItem(10, 1)]), 7);
            self::fail('the only rate ships to Bulgaria');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_shipping_required', $e->errorCode);
            self::assertSame('The order cannot be shipped to this address.', $e->getMessage());
        }
        self::assertSame(5, $this->available());
    }

    public function testAnOrderThatShipsNeedsARateAndAnAccountMustExist(): void
    {
        try {
            $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(10, 1)]), 7);
            self::fail('no rate');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_shipping_required', $e->errorCode);
        }
        self::assertSame(5, $this->available(), 'nothing was taken');

        $this->expectException(CustomerNotFound::class);
        $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 1)], customerId: 99), 7);
    }

    private function available(): ?int
    {
        return $this->shop->stock->stock(StockItemRef::product(10))->available;
    }

    private static function address(string $country): AddressData
    {
        return new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', PostcodeFormat::example($country) ?? '1000', $country, '+359 2 000 0000');
    }

    public function testAUnitPriceWithMoreDecimalsThanTheCurrencyIsTakenInCents(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address('BG'), [new EditedItem(20, 3, unitPrice: '1.2345')], payment: 'bank_transfer'), 7);

        self::assertSame(['1.23', '3.69', '0.74', '4.43'], [$order->lines[0]->unitPrice, $order->lines[0]->total, $order->itemsTax, $order->total], 'the order is placed, and adds up');
    }
}

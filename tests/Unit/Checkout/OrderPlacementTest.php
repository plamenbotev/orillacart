<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Ordering\Application\OrderSummaries;
use OrillaCart\Ordering\Domain\Event\OrderPlaced;
use OrillaCart\Ordering\Domain\OrderSearch;
use OrillaCart\Settings\Application\Dto\UpdateLegalSettings;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingClass;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\LampShopCheckout;
use PHPUnit\Framework\TestCase;

/**
 * Placing an order from the cart: what it is checked for, what it takes and records, and what two requests at once
 * do not do.
 */
final class OrderPlacementTest extends TestCase
{
    use LampShopCheckout;

    public function testCashOnDeliveryPutsTheOrderOnHoldTakesTheStockAndEmptiesTheCart(): void
    {
        $owner = $this->cart([10, 2], [20, 1]);
        // Counted from the checkout on: setting up the shop saves products in transactions too. The jobs it
        // pushes run after it, in transactions of their own, so they wait here.
        $this->shop->jobs->immediate = false;
        $before = $this->shop->transactions->outermost;

        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));

        self::assertSame(['on_hold', '95.59', null], [$placed->status, $placed->total, $placed->redirectUrl]);
        self::assertSame('https://shop.test/?orillacart_order=' . $this->shop->receipts->issue($placed->number), $placed->receiptUrl);
        self::assertSame(1, $this->shop->stock->stock(StockItemRef::product(10))->available);
        self::assertSame(0, $this->shop->cartReads->cart($owner)->cart->items);
        self::assertSame(4, $this->shop->transactions->outermost - $before, 'stock and order were saved together, then the payment was kept (outside, as a provider may be asked), then the cart was emptied, then the order was put on hold');

        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['Cash on delivery', 'Have the cash ready.', 'Courier – Bulgaria', 'ada@example.com'], [$order->paymentName, $order->paymentNote, $order->shipping, $order->email]);
        self::assertSame(['Lamp', 2, '33.33', '66.66'], [$order->lines[0]->name, $order->lines[0]->quantity, $order->lines[0]->unitPrice, $order->lines[0]->total]);
        self::assertSame('Sofia', $order->shippingAddress?->city);
    }

    public function testWhereCheckoutAsksToAcceptTheTermsAnOrderWithoutIsRefusedAndOneWithIsNoted(): void
    {
        $this->shop->legal->update(new UpdateLegalSettings(terms: 1, acceptTerms: true));

        try {
            $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('cash_on_delivery'));
            self::fail('placed without the terms');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_terms_not_accepted', $e->errorCode);
        }
        $order = $this->order('cash_on_delivery');
        $placed = $this->shop->placement->placeOrder($this->cart([10, 1]), new PlaceOrder($order->email, $order->billing, shippingOption: $order->shippingOption, payment: $order->payment, acceptsTerms: true));

        self::assertContains('The customer accepted the terms of sale.', array_column($this->shop->orders->order($placed->number)->notes, 'text'));
    }

    public function testWhileTheShopOpensSoonVisitorsCannotOrderButAManagerTriesIt(): void
    {
        $this->shop->opening->close();

        try {
            $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('cash_on_delivery'));
            self::fail('a visitor ordered');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_opening_soon', $e->errorCode);
        }
        $this->shop->visitor->loggedIn = true;
        $this->shop->visitor->capabilities = [Capability::MANAGE_SHOP];
        self::assertSame('on_hold', $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('cash_on_delivery'))->status);
    }

    public function testAnOrderThatWouldCostOtherThanTheCustomerSawIsNotPlaced(): void
    {
        $owner = $this->cart([10, 2], [20, 1]);
        $seen = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: 'rate:' . $this->courier))->total;
        $this->shop->products->save(10, new SaveProduct('35', weight: '2.5'));

        try {
            $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery', expectedTotal: $seen));
            self::fail('The lamp costs more than the customer saw.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_cart_changed', $e->errorCode);
        }
        self::assertSame(3, $this->shop->stock->stock(StockItemRef::product(10))->available, 'nothing was taken');

        $now = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: 'rate:' . $this->courier))->total;
        self::assertSame(['95.59', '99.6'], [$seen, $now]);
        self::assertSame($now, $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery', expectedTotal: $now))->total);
    }

    public function testAFreeOrderNeedsNoPaymentAndGoesStraightToProcessing(): void
    {
        $owner = $this->cart([30, 1]);
        $this->shop->jobs->immediate = false;
        $before = $this->shop->transactions->outermost;
        $placed = $this->shop->placement->placeOrder($owner, $this->order(null, rate: null));

        self::assertSame(['processing', '0'], [$placed->status, $placed->total]);
        self::assertSame(2, $this->shop->transactions->outermost - $before, 'placed and paid together, then the cart was emptied');
        self::assertNull($this->shop->orders->order($placed->number)->shippingAddress, 'nothing ships');
    }

    public function testASecondSubmitWhileTheOrderIsBeingPlacedPlacesNoSecondOrder(): void
    {
        $owner = $this->cart([10, 1]);
        $second = null;
        $this->shop->payPalApi->whileCreating = function () use ($owner, &$second): void {
            $this->shop->payPalApi->whileCreating = null;
            try {
                $this->shop->placement->placeOrder($owner, $this->order('paypal'));
            } catch (CheckoutRuleViolation $e) {
                $second = $e->errorCode;
            }
        };

        $placed = $this->shop->placement->placeOrder($owner, $this->order('paypal'));

        self::assertSame('orillacart_order_in_progress', $second);
        self::assertCount(1, $this->shop->orderRecords->orders);
        self::assertNotNull($placed->redirectUrl);
        self::assertSame(2, $this->shop->stock->stock(StockItemRef::product(10))->available, 'stock taken once');
    }

    public function testTwoShoppersCheckingOutTheLastLampsAtOnceGetOneOrder(): void
    {
        $first = $this->cart([10, 3]);
        $second = $this->cart([10, 1]);
        $refused = null;
        // The second shopper places while the first one's payment is being started at PayPal.
        $this->shop->payPalApi->whileCreating = function () use ($second, &$refused): void {
            $this->shop->payPalApi->whileCreating = null;
            try {
                $this->shop->placement->placeOrder($second, $this->order('bank_transfer'));
            } catch (CheckoutRuleViolation $e) {
                $refused = $e->errorCode;
            }
        };

        $this->shop->placement->placeOrder($first, $this->order('paypal'));

        self::assertSame('orillacart_cart_changed', $refused, 'the first order took the last three');
        self::assertCount(1, $this->shop->orderRecords->orders);
        self::assertSame(0, $this->shop->stock->stock(StockItemRef::product(10))->available);
        self::assertNotNull($this->shop->cartReads->contents($second), 'the second shopper keeps the cart');
    }

    public function testACartLeftMarkedByARequestThatDiedCanBeOrderedFromAgain(): void
    {
        $owner = $this->cart([10, 1]);
        $cartId = $this->shop->cartReads->contents($owner)?->cartId;
        self::assertIsInt($cartId);
        $this->shop->transactions->run(fn() => $this->shop->cartPlacing->lockForOrder($cartId));
        $this->shop->transactions->run(fn() => $this->shop->cartPlacing->placing($cartId, 999));

        try {
            $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'));
            self::fail('an order is being placed');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_order_in_progress', $e->errorCode);
        }

        $this->shop->clock->modify('+3 minutes');
        self::assertSame('on_hold', $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'))->status);
    }

    public function testStockIsCheckedAgainWhenTheOrderIsPlaced(): void
    {
        $owner = $this->cart([10, 3]);
        $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('bank_transfer'));

        try {
            $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'));
            self::fail('only two lamps are left');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_cart_changed', $e->errorCode);
        }
        self::assertCount(1, $this->shop->orderRecords->orders);
    }

    public function testShippingAndPaymentMustBeOnesThatAreOffered(): void
    {
        $owner = $this->cart([10, 1]);
        foreach ([
            'orillacart_shipping_required' => $this->order('bank_transfer', rate: null),
            'orillacart_payment_required' => $this->order(null),
        ] as $code => $order) {
            try {
                $this->shop->placement->placeOrder($owner, $order);
                self::fail($code);
            } catch (CheckoutRuleViolation $e) {
                self::assertSame($code, $e->errorCode);
            }
        }

        // Cash on delivery is for customers billed in Bulgaria only, wherever the order ships.
        $germanBilling = $this->order('cash_on_delivery', country: 'DE');
        $this->expectExceptionMessage('Choose how to pay.');
        $this->shop->placement->placeOrder($owner, new PlaceOrder($germanBilling->email, $germanBilling->billing, $this->order(null)->billing, 'rate:' . $this->courier, 'cash_on_delivery'));
    }

    public function testTheShopTakesOrdersOnlyFromCountriesItSellsToAndNotAsACatalog(): void
    {
        $owner = $this->cart([10, 1]);
        $settings = $this->shop->settings->load();
        $this->shop->settings->save(new StoreSettings($settings->currency, 2, $settings->weightUnit, $settings->dimensionUnit, 'BG', sellTo: ['DE']));
        foreach ([
            fn() => $this->shop->placement->placeOrder($owner, $this->order('bank_transfer')),
            function () use ($settings): void {
                $this->shop->settings->save(new StoreSettings($settings->currency, 2, $settings->weightUnit, $settings->dimensionUnit, 'BG', catalogOnly: true));
                $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('bank_transfer'));
            },
        ] as $index => $attempt) {
            try {
                $attempt();
                self::fail('Ordered anyway, attempt ' . $index);
            } catch (CartRuleViolation|CheckoutRuleViolation $e) {
                self::assertSame($index === 0 ? 'orillacart_country_not_served' : 'orillacart_catalog_only', $e->errorCode);
            }
        }
        self::assertSame(0, $this->shop->orderRecords->search(new OrderSearch(), 0, 10)[1], 'no order');
    }

    public function testAnEmptyCartCannotBeOrdered(): void
    {
        $this->expectException(CheckoutRuleViolation::class);

        $this->shop->placement->placeOrder(new CartOwner(null), $this->order('bank_transfer'));
    }

    public function testPlacingAnOrderIsAnnounced(): void
    {
        $placed = [];
        $this->shop->events->addListener(OrderPlaced::class, static function (OrderPlaced $event) use (&$placed): void {
            $placed[] = $event->orderId;
        });

        $order = $this->shop->placement->placeOrder($this->cart([20, 1]), $this->order('bank_transfer', rate: null));

        self::assertSame([$order->number], $placed);
    }

    public function testABackorderSellsMoreThanIsInStockAndOwesTheRest(): void
    {
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', backorders: 'notify'));
        $owner = $this->cart([10, 5]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'));
        self::assertSame([5, 2], [$summary->lines[0]->quantity, $summary->lines[0]->backordered], 'three in stock, two on backorder');
        self::assertSame(2, $this->shop->cartReads->cart($owner)->cart->lines[0]->backordered);

        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
        $line = $this->shop->orders->order($placed->number)->lines[0];
        self::assertSame([5, 2, true], [$line->quantity, $line->backordered, $line->backorderShown]);
        $notice = array_search("ada@example.com: [Lamp Shop] Some items of order #{$placed->number} come later", $this->shop->mail->summary(), true);
        self::assertIsInt($notice, 'the customer hears which items come later');
        self::assertStringContainsString('Lamp × 2', $this->shop->mail->emails[$notice]->html ?? '');
        self::assertSame([[$this->room, -2]], array_map(static fn($level): array => [$level->stockroomId, $level->quantity], $this->shop->stock->stock(StockItemRef::product(10))->levels));
        self::assertSame(0, $this->shop->stock->available([StockItemRef::product(10)]));

        $this->shop->orders->cancel($placed->number);
        self::assertSame(3, $this->shop->stock->available([StockItemRef::product(10)]), 'cancelled: nothing owed, the three back');
    }

    public function testABackorderTheCustomerIsNotToldOfIsStillRecordedForTheShop(): void
    {
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', backorders: 'yes'));
        $owner = $this->cart([10, 4]);

        self::assertSame(0, $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->lines[0]->backordered);
        $line = $this->shop->orders->order($this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'))->number)->lines[0];
        self::assertSame([1, false], [$line->backordered, $line->backorderShown]);
    }

    public function testABackorderLimitStopsWhatTheShopOwes(): void
    {
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', backorders: 'notify', backorderLimit: 2));
        self::assertSame(5, $this->shop->catalog->offer(10)->available, 'three in stock and two to owe');

        $this->shop->placement->placeOrder($this->cart([10, 4]), $this->order('cash_on_delivery'));
        $last = $this->cart([10, 1]);
        $this->shop->placement->placeOrder($last, $this->order('cash_on_delivery'));
        self::assertSame([[$this->room, -2]], array_map(static fn($level): array => [$level->stockroomId, $level->quantity], $this->shop->stock->stock(StockItemRef::product(10))->levels), 'two owed, the most it may');

        $this->expectException(CartRuleViolation::class);
        $this->cart([10, 1]);
    }

    public function testWithoutBackordersTheCartStopsAtTheStock(): void
    {
        $this->expectException(CartRuleViolation::class);
        $this->cart([10, 4]);
    }

    public function testAnOrderBelowTheShopsMinimumIsNotPlaced(): void
    {
        $settings = $this->shop->settings->load();
        $this->shop->settings->save(new StoreSettings($settings->currency, 2, $settings->weightUnit, $settings->dimensionUnit, 'BG', minimumOrder: Money::of('100')));
        $owner = $this->cart([10, 2], [20, 1]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'));
        self::assertSame(['100', '25.34'], [$summary->minimumOrder, $summary->minimumShort], 'the items before tax, 74.66, are 25.34 short');
        try {
            $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
            self::fail('An order below the minimum was placed.');
        } catch (CheckoutRuleViolation $violation) {
            self::assertSame('orillacart_below_minimum_order', $violation->errorCode);
            self::assertSame('Orders start at 100.00 EUR. Add more items to order.', $violation->getMessage());
        }

        $owner = new CartOwner($this->shop->cartAdding->add($owner, new AddToCart(10))->newToken ?? $owner->token);
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->minimumShort);
        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
        self::assertSame('on_hold', $this->shop->orders->order($placed->number)->status, 'placed above the minimum');
    }

    public function testAProductsShippingClassChoosesTheRatesUntilTheClassIsDeleted(): void
    {
        $bulky = $this->shop->shippingClasses->create(new SaveShippingClass('Bulky'))->id;
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', shippingClassId: $bulky));
        $freight = $this->shop->carriers->create(new SaveCarrier('Freight', rates: [new SaveShippingRate('Pallet', '40', shippingClasses: [$bulky])]))->id;
        $names = fn(): array => array_map(static fn($option): string => $option->name, $this->shop->checkoutSummary->summary($this->cart([10, 1]), new CheckoutDetails('BG'))->shippingOptions);

        self::assertSame(['Bulgaria', 'Pallet'], $names());
        $this->shop->carriers->update($freight, new SaveCarrier('Freight', rates: [new SaveShippingRate('Pallet', '40', shippingClasses: [0])]));
        self::assertSame(['Bulgaria'], $names());

        $this->shop->shippingClasses->delete($bulky);
        self::assertNull($this->shop->products->product(10)->shippingClassId);
        self::assertSame(['Bulgaria', 'Pallet'], $names(), 'now an item without a class');
    }

    public function testOrderingClaimsTheVisitorsCartACustomerLoggedInWith(): void
    {
        // The customer fills a visitor's cart and logs in through the API alone: no page of the storefront made
        // the cart theirs.
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);

        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));

        self::assertSame(7, $this->shop->orders->order($placed->number)->customerId);
        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($visitor->token))->cart->items, 'the visitor\'s token opens nothing now');
    }

    public function testAnOrderWaitsWhenClaimingJoinsWhatTheAccountsCartHeld(): void
    {
        // The account's cart holds an e-book the customer did not see in the browser's cart.
        $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(20));
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);
        self::assertSame(1, $this->shop->cartReads->cart($owner)->cart->items, 'reading joined nothing');

        try {
            $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
            self::fail('The order was placed with an item the customer had not read.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_cart_joined', $e->errorCode);
        }

        self::assertSame(2, $this->shop->cartReads->cart($owner)->cart->items, 'joined: they read both now');
        self::assertCount(1, $this->shop->cartRecords->carts);
        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
        self::assertEqualsCanonicalizing(['Lamp', 'E-book'], array_map(static fn($line): string => $line->name, $this->shop->orders->order($placed->number)->lines));
    }

    /**
     * PLAN 351 and 352: an order adjuster prices by the answers to checkout's questions (a "use my points" box),
     * and the order's summary for add-ons shows each line's adjustments, so the add-on can settle what it gave.
     */
    public function testAnOrderAdjusterSeesTheCheckoutAnswersAndTheSummaryShowsWhatItTookOff(): void
    {
        $seen = [];
        $this->shop->extensions->orderAdjusters[] = new class (static function (array $fields) use (&$seen): void {
            $seen[] = $fields;
        }) implements OrderAdjuster {
            public function __construct(private readonly \Closure $record) {}

            public function id(): string
            {
                return 'points';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                ($this->record)($query->fields);

                return ($query->fields['use_points'] ?? null) === '1' ? [new Adjustment('Points', '-2.00', null, '200 points')] : [];
            }
        };
        $owner = $this->cart([10, 1]);

        $before = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG'));
        $with = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG', fields: ['use_points' => '1']));
        self::assertSame([[], ['use_points' => '1']], $seen, 'the summary carries the answers so far');
        self::assertSame('2.4', (string) Money::of($before->total)->subtract(Money::of($with->total)), '2.00 off, and the 20% tax on it');

        $order = $this->order('bank_transfer');
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder($order->email, $order->billing, shippingOption: $order->shippingOption, payment: $order->payment, fields: ['use_points' => true, 'gift' => false]));
        self::assertSame(['use_points' => '1'], $seen[\count($seen) - 1], 'a ticked box is "1", an unticked one absent');

        $summary = OrderSummaries::summary($this->shop->orders->order($placed->number));
        self::assertSame([['kind' => 'adjuster', 'source' => 'points', 'label' => 'Points', 'amount' => '-2', 'scope' => 'order', 'reason' => '200 points']], $summary->lines[0]->adjustments);
        self::assertSame('2', $summary->discount);
    }

    public function testAResubmitThatPricedBeforeTheCartWasClearedPlacesNoSecondOrder(): void
    {
        $owner = $this->cart([10, 1]);
        $first = null;
        // The resubmit reads the cart and prices it; the first submit then places its order and clears the cart,
        // before the resubmit reaches the cart's lock.
        $this->shop->extensions->orderAdjusters[] = new class (function () use ($owner, &$first): void {
            $first = $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'))->number;
        }) implements OrderAdjuster {
            private ?\Closure $once;

            public function __construct(\Closure $once)
            {
                $this->once = $once;
            }

            public function id(): string
            {
                return 'race';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                if ($this->once !== null) {
                    $race = $this->once;
                    $this->once = null;
                    $race();
                }

                return [];
            }
        };

        try {
            $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'));
            self::fail('the cart was emptied by the first order');
        } catch (CartRuleViolation $e) {
            self::assertSame('orillacart_cart_empty', $e->errorCode);
        }

        self::assertNotNull($first);
        self::assertCount(1, $this->shop->orderRecords->orders);
        self::assertSame(2, $this->shop->stock->stock(StockItemRef::product(10))->available, 'stock taken once');
    }
}

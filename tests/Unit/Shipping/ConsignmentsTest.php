<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shipping;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveBundle;
use OrillaCart\Catalog\Application\Dto\SaveBundleItem;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Application\Dto\QuoteOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Extension\Shipping\CustomsDeclaration;
use OrillaCart\Extension\Shipping\CustomsGoods;
use OrillaCart\Extension\Shipping\Tracking;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Ordering\Application\Dto\ChangeOrderContact;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shipping\Application\Dto\BookShipment;
use OrillaCart\Shipping\Application\Dto\CustomsLackView;
use OrillaCart\Shipping\Application\Dto\OrderShipmentsView;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveParcel;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Shipping\Application\Dto\SendShipment;
use OrillaCart\Shipping\Application\Dto\ShipItem;
use OrillaCart\Shipping\Application\Dto\ShipmentArrived;
use OrillaCart\Shipping\Application\Dto\ShippedItemView;
use OrillaCart\Shipping\Application\Dto\TestShippingSettings;
use OrillaCart\Shipping\Application\ShippingMethods;
use OrillaCart\Shipping\Application\TrackConsignments;
use OrillaCart\Shipping\Domain\Consignment;
use OrillaCart\Shipping\Domain\Event\ConsignmentBooked;
use OrillaCart\Shipping\Domain\Event\ConsignmentDelivered;
use OrillaCart\Shipping\Domain\ShippingRuleViolation;
use OrillaCart\Tax\Application\Dto\SaveImportRegistration;
use OrillaCart\Tax\Application\Dto\SaveImportSchemes;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use OrillaCart\Tests\Fixtures\Jobs\RecordedProgress;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use PHPUnit\Framework\TestCase;

/**
 * A courier's add-on at work: pickup points at checkout, then booking, labelling, cancelling and tracking the
 * shipment from the order.
 */
final class ConsignmentsTest extends TestCase
{
    private TestShop $shop;
    private TestShipMethod $courier;
    private int $carrier;

    protected function setUp(): void
    {
        $this->courier = new TestShipMethod();
        $this->shop = new TestShop(shippingMethods: [$this->courier]);
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', weight: '2', stockMode: 'always_available'));
        $this->carrier = $this->shop->carriers->create(new SaveCarrier('Speedy', method: TestShipMethod::ID, methodSettings: ['account' => 'A-1']))->id;
        $this->shop->paymentMethods->update('cash_on_delivery', new SavePaymentMethod('Cash on delivery', true));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
    }

    public function testTheCouriersSettingsAreTriedAtTheCourier(): void
    {
        self::assertTrue(new ShippingMethods(new FixedExtensions([], [$this->courier]))->methods()[0]->testable);
        self::assertTrue($this->shop->carriers->test(TestShipMethod::ID, new TestShippingSettings(['account' => 'A-1'], $this->carrier))->works);
        $refused = $this->shop->carriers->test(TestShipMethod::ID, new TestShippingSettings(['account' => 'B-2']));
        self::assertSame([false, 'The courier does not know this account.'], [$refused->works, $refused->problem]);
    }

    public function testAServiceToAnOfficeAsksTheCustomerToChooseOne(): void
    {
        $owner = $this->cart();
        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: $this->option('office'), shippingPostcode: '1000'));
        self::assertSame(['SOF-1', 'SOF-2'], array_map(static fn($point): string => $point->id, $summary->pickupPoints));
        self::assertSame([], $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: $this->option('express')))->pickupPoints, 'a service to the door');

        try {
            $this->shop->placement->placeOrder($owner, $this->order('office', 'cash_on_delivery'));
            self::fail('no office chosen');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_pickup_point_required', $e->errorCode);
        }
        $placed = $this->shop->placement->placeOrder($owner, $this->order('office', 'cash_on_delivery', 'SOF-2'));
        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['SOF-2', 'Locker Mall, 101 Bulgaria Blvd, 1404 Sofia'], [$order->pickupPointId, $order->pickupPoint]);
    }

    public function testAnOfficeFoundByTheCityIsOfferedAndTakenAtCheckoutAndOnTheOrder(): void
    {
        $varna = new AddressData('Ada', 'Lovelace', '1 Primorski Blvd', 'Varna', '9000', 'BG', '+359 2 000 0000');
        $owner = $this->cart();
        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG', shippingOption: $this->option('office'), shippingPostcode: '9000', shippingCity: 'Varna'));
        self::assertContains('VAR-1', array_column($summary->pickupPoints, 'id'));

        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', $varna, shippingOption: $this->option('office'), payment: 'bank_transfer', pickupPoint: 'VAR-1'));

        self::assertSame('VAR-1', $this->shop->orders->order($placed->number)->pickupPointId);
        self::assertSame('VAR-1', $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 2)], $this->option('office'), 'VAR-1'), 7)->pickupPointId, 'the one the order screen lists');
        self::assertContains('VAR-1', array_column($this->shop->manualOrders->quote(new QuoteOrder([new EditedItem(10, 1)], 'BG', shippingCountry: 'BG', shippingPostcode: '9000', shippingOption: $this->option('office'), shippingCity: 'Varna'))->pickupPoints, 'id'));
    }

    public function testACourierIsToldWhatTheItemsOfTheShipmentCostAfterDiscounts(): void
    {
        $this->shop->content->add(20, 'Shade');
        $this->shop->products->save(20, new SaveProduct('10', weight: '0.5', stockMode: 'always_available'));
        $this->shop->coupons->create(new SaveCoupon('TENTH', 'percent', '10'));
        $owner = $this->cart(2);
        $this->shop->cartAdding->add($owner, new AddToCart(20));
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('TENTH'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order('express', 'bank_transfer'));
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);

        $this->shop->consignments->book($placed->number, new BookShipment(1, [new ShipItem(0, 1)]), 7);
        $this->shop->consignments->book($placed->number, new BookShipment(), 7);

        self::assertSame(['27', '36'], array_column($this->courier->booked, 'declaredValue'), 'one lamp of two, then the other with the shade');
        self::assertSame(['27', '36'], array_map(static fn($request): string => $request->contents->subtotal, $this->courier->booked));
    }

    public function testAShipmentWithNoNewsHadItsTurnToBeAskedAbout(): void
    {
        $numbers = [];
        foreach ([1, 2] as $ignored) {
            $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'));
            $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
            $numbers[] = $this->shop->consignments->book($placed->number, new BookShipment(), 7)->id;
            $this->shop->clock->modify('+1 minute');
        }
        [$first, $second] = $numbers;
        $this->courier->tracking = ['TS1' => new Tracking(Tracking::BOOKED), 'TS2' => new Tracking(Tracking::BOOKED)];
        self::assertSame([$first, $second], $this->shop->consignments->onTheWay());

        self::assertFalse($this->shop->consignments->track($first), 'nothing new');

        self::assertSame([$second, $first], $this->shop->consignments->onTheWay(), 'the other is asked about next');
        $this->shop->clock->modify('+1 minute');
        $this->shop->carriers->delete($this->carrier);
        self::assertFalse($this->shop->consignments->track($second), 'nobody to ask');
        self::assertSame([$first, $second], $this->shop->consignments->onTheWay());
    }

    public function testAnOrderOnHoldMovedToAnOfficeServiceNeedsAnOfficeAndKeepsIt(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('economy', 'bank_transfer'));
        self::assertSame(['SOF-1', 'SOF-2'], array_map(static fn($point): string => $point->id, $this->shop->editing->pickupPoints($placed->number, $this->option('office'))));

        try {
            $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 1)], $this->option('office')), 7);
            self::fail('no office');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_pickup_point_required', $e->errorCode);
        }
        self::assertSame('SOF-2', $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 1)], $this->option('office'), 'SOF-2'), 7)->pickupPointId);
        self::assertSame('SOF-2', $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 2)], $this->option('office')), 7)->pickupPointId, 'kept');
        self::assertNull($this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 2)], $this->option('express')), 7)->pickupPointId, 'to the door again');
    }

    /**
     * Design 79: an edit asks the courier before its transaction, and prices in it from the answers, even when the
     * courier's answers are kept nowhere. Its own use of a code at its limit does not count against it.
     */
    public function testAnEditAsksTheCourierOnceOutsideItsTransactionWhateverTheCacheKeeps(): void
    {
        $this->shop->coupons->create(new SaveCoupon('ONCE', 'percent', '10', usageLimit: 1));
        $owner = $this->cart();
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('ONCE'));
        $placed = $this->shop->placement->placeOrder($owner, $this->order('office', 'bank_transfer', 'SOF-1'));
        $this->shop->rateCache->forgets = true;
        $this->shop->rateCache->rows = [];
        $asked = $this->courier->quotes;

        $edited = $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 2)], $this->option('office')), 7);

        self::assertSame(1, $this->courier->quotes - $asked, 'asked once, before the transaction: in it the order is priced from that answer');
        self::assertSame(['SOF-1', ['ONCE']], [$edited->pickupPointId, array_map(static fn($discount): string => $discount->code, $edited->discounts)], 'the code the order used last is still its own');
    }

    public function testTheShopBooksTheShipmentPrintsItsLabelAndCanCancelItBeforeThePickUp(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('office', 'cash_on_delivery', 'SOF-1'));
        self::assertSame(['bookable' => true, 'carrier' => 'Speedy'], ['bookable' => $this->shop->consignments->forOrder($placed->number)->bookable, 'carrier' => $this->shop->consignments->forOrder($placed->number)->carrier]);

        $booked = $this->shop->consignments->book($placed->number, new BookShipment(2), 7);
        self::assertSame(['TS1', 'https://track.test/TS1', 'booked'], [$booked->number, $booked->trackingUrl, $booked->status]);
        $request = $this->courier->booked[0];
        self::assertSame(['office', 'SOF-1', $placed->total, 2, '2'], [$request->service, $request->pickupPointId, $request->cashOnDelivery, $request->parcels, $request->contents->weight()], 'the courier collects the unpaid total');
        self::assertContains('Shipment TS1 booked with Speedy.', array_map(static fn($note): string => $note->text, $this->shop->orders->order($placed->number)->notes));
        $mails = $this->shop->mail->summary();
        self::assertSame("ada@example.com: [Lamp Shop] Follow your order #{$placed->number}", end($mails), 'the customer can follow it');
        self::assertStringContainsString('href="https://track.test/TS1"', $this->shop->mail->emails[\count($mails) - 1]->html);

        try {
            $this->shop->consignments->book($placed->number, new BookShipment(), 7);
            self::fail('everything is in a shipment');
        } catch (ShippingRuleViolation $e) {
            self::assertSame('orillacart_nothing_to_ship', $e->errorCode);
        }
        $label = $this->shop->consignments->label($booked->id);
        self::assertSame(['label-TS1.pdf', '%PDF-1.4 label of TS1'], [$label->filename, base64_decode($label->content, true)]);

        self::assertSame('cancelled', $this->shop->consignments->cancel($booked->id, 7)->status);
        $again = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        $this->courier->pickedUp[] = $again->number;
        $this->expectException(ShippingRuleViolation::class);
        $this->shop->consignments->cancel($again->id, 7);
    }

    public function testABookingReadsWhatIsLeftUnderTheOrdersLockSoASecondIsRefused(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'cash_on_delivery'));
        $locks = \count($this->shop->transactions->locks);
        $before = $this->shop->transactions->outermost;

        $this->shop->consignments->book($placed->number, new BookShipment(), 7);

        $taken = \array_slice($this->shop->transactions->locks, $locks);
        self::assertSame([$before + 1, "order:{$placed->number}"], $taken[0] ?? null, 'the order is locked first, in the booking\'s own transaction');
        try {
            $this->shop->consignments->book($placed->number, new BookShipment(), 7);
            self::fail('booked twice');
        } catch (ShippingRuleViolation $e) {
            self::assertSame('orillacart_nothing_to_ship', $e->errorCode);
        }
        self::assertCount(1, $this->courier->booked, 'the courier was asked once');
    }

    public function testAShippingMethodThatBreaksIsAReadableRefusal(): void
    {
        $order = $this->order('office', 'cash_on_delivery', 'SOF-1');
        $placed = $this->shop->placement->placeOrder($this->cart(), new PlaceOrder($order->email, new AddressData('Ada', 'Lovelace', 'Bug Street', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $order->shippingOption, payment: $order->payment, pickupPoint: $order->pickupPoint));

        try {
            $this->shop->consignments->book($placed->number, new BookShipment(), 7);
            self::fail('the method broke');
        } catch (ShippingRuleViolation $e) {
            self::assertSame(['orillacart_courier_failed', 'The shipping method failed: An add-on bug.'], [$e->errorCode, $e->getMessage()]);
        }
        // It may have broken after the courier booked it (PLAN 1138): the items stay held until the shop checked.
        self::assertSame(['unanswered'], array_map(static fn($shipment): string => $shipment->status, $this->shop->consignments->forOrder($placed->number)->shipments));
    }

    /**
     * PLAN 1138: every failure of a booking let its items go, though a timeout may come after the courier booked
     * it: booking again booked, and paid for, the same parcel twice. Only the courier's sure refusal lets them go;
     * no answer keeps the shipment unanswered, its items held, until the shop checked with the courier.
     */
    public function testABookingWithNoAnswerHoldsItsItemsUntilTheShopCheckedWithTheCourier(): void
    {
        $order = $this->order('express', 'cash_on_delivery');
        $placed = $this->shop->placement->placeOrder($this->cart(), new PlaceOrder($order->email, new AddressData('Ada', 'Lovelace', 'Timeout Street', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $order->shippingOption, payment: $order->payment));

        try {
            $this->shop->consignments->book($placed->number, new BookShipment(), 7);
            self::fail('the courier did not answer');
        } catch (ShippingRuleViolation $e) {
            self::assertSame('orillacart_courier_unanswered', $e->errorCode);
        }

        $shipments = $this->shop->consignments->forOrder($placed->number);
        self::assertFalse($shipments->bookable, 'its items are held: booking again could book them twice');
        self::assertSame(['unanswered'], array_map(static fn($shipment): string => $shipment->status, $shipments->shipments));
        self::assertStringContainsString('Check with the courier', implode(' ', array_map(static fn($note): string => $note->text, $this->shop->orders->order($placed->number)->notes)));
        try {
            $this->shop->consignments->book($placed->number, new BookShipment(), 7);
            self::fail('booked twice');
        } catch (ShippingRuleViolation $e) {
            self::assertSame('orillacart_nothing_to_ship', $e->errorCode);
        }
        self::assertCount(1, $this->courier->booked, 'the courier was asked once');

        // The shop checked: nothing was booked. It lets the shipment go at once, with no number to cancel.
        $this->shop->consignments->cancel($shipments->shipments[0]->id, 7);
        self::assertTrue($this->shop->consignments->forOrder($placed->number)->bookable);
    }

    /** PLAN 1141: no items meant every item left; it is refused, and every item is the items left out. */
    public function testAnEmptyListOfItemsIsRefusedAndItemsLeftOutAreEverythingLeft(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'cash_on_delivery'));

        foreach ([fn() => $this->shop->consignments->book($placed->number, new BookShipment(items: []), 7), fn() => $this->shop->consignments->send($placed->number, new SendShipment('Post', [new SaveParcel('P1')], []), 7)] as $empty) {
            try {
                $empty();
                self::fail('an empty list of items');
            } catch (ShippingRuleViolation $e) {
                self::assertSame('orillacart_nothing_to_ship', $e->errorCode);
            }
        }
        self::assertSame([], $this->courier->booked, 'the courier was not asked');

        $booked = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        self::assertNotSame([], $booked->items);
        self::assertSame([], $this->shop->consignments->forOrder($placed->number)->left, 'everything left went');
    }

    public function testACouriersSureRefusalLetsTheItemsGo(): void
    {
        $order = $this->order('express', 'cash_on_delivery');
        $placed = $this->shop->placement->placeOrder($this->cart(), new PlaceOrder($order->email, new AddressData('Ada', 'Lovelace', 'Nowhere', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $order->shippingOption, payment: $order->payment));

        try {
            $this->shop->consignments->book($placed->number, new BookShipment(), 7);
            self::fail('refused');
        } catch (ShippingRuleViolation $e) {
            self::assertSame(['orillacart_courier_refused', 'The courier did not book the shipment: The address is not served.'], [$e->errorCode, $e->getMessage()]);
        }

        $shipments = $this->shop->consignments->forOrder($placed->number);
        self::assertTrue($shipments->bookable, 'nothing was booked: the items are free');
        self::assertSame([], $shipments->shipments);
    }

    /**
     * PLAN 1073: the courier is asked between two transactions. A booking whose answer never came (the request was
     * cut off) holds its items until the shop lets it go, which it may once the courier had time to answer.
     */
    public function testABookingTheCourierNeverAnsweredHoldsItsItemsUntilTheShopLetsItGo(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'cash_on_delivery'));
        $cutOff = Consignment::booking($placed->number, $this->carrier, 'Speedy', TestShipMethod::ID, $this->shop->clock->now(), [0 => 2]);
        $this->shop->transactions->run(fn() => $this->shop->consignmentRecords->save($cutOff));
        self::assertFalse($this->shop->consignments->forOrder($placed->number)->bookable, 'its items are held');

        try {
            $this->shop->consignments->cancel($cutOff->id(), 7);
            self::fail('let go while the courier may still answer');
        } catch (ShippingRuleViolation $e) {
            self::assertSame('orillacart_shipment_being_booked', $e->errorCode);
        }
        $this->shop->clock->modify('+11 minutes');
        $this->shop->consignments->cancel($cutOff->id(), 7);

        self::assertTrue($this->shop->consignments->forOrder($placed->number)->bookable);
        self::assertSame([], $this->courier->booked, 'the courier was asked nothing: there was no number to cancel');
        self::assertStringContainsString('check with the courier', implode(' ', array_map(static fn($note): string => $note->text, $this->shop->orders->order($placed->number)->notes)));
    }

    public function testTrackingFollowsTheShipmentAndADeliveryCompletesTheShippedOrder(): void
    {
        $told = $this->shop->announced(ConsignmentBooked::class, ConsignmentDelivered::class);
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'));
        $booked = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('shipped'), 7);
        self::assertStringContainsString('https://track.test/TS1', $this->shop->mail->emails[\count($this->shop->mail->emails) - 1]->html, 'the shipped email links the tracking');

        self::assertSame([$booked->id], $this->shop->consignments->onTheWay());
        self::assertTrue($this->shop->consignments->track($booked->id));
        self::assertFalse($this->shop->consignments->track($booked->id), 'nothing new');
        self::assertSame(['on_the_way', 'At the depot'], [$this->shop->consignments->forOrder($placed->number)->shipments[0]->status, $this->shop->consignments->forOrder($placed->number)->shipments[0]->tracking]);

        $this->courier->tracking[$booked->number] = new Tracking(Tracking::DELIVERED, 'Delivered to the customer');
        $this->shop->jobs->jobs->push(TrackConsignments::TYPE, [], (string) $booked->id);
        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['shipped', null], [$order->status, $order->paidAt], 'arriving does not pay a bank transfer');
        self::assertStringContainsString('The order is not paid yet, so it stays shipped', $order->notes[\count($order->notes) - 1]->text);
        self::assertSame([['shipment_booked', $placed->number, $booked->id, 'Speedy', 'TS1'], ['shipment_delivered', $placed->number, $booked->id]], $told->getArrayCopy(), 'what add-ons are told, once each');
    }

    public function testABookedShipmentTheCourierHasNotCollectedLeavesTheOrderAndCanStillBeCancelled(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'));
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
        $booked = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        $this->courier->tracking[$booked->number] = new Tracking(Tracking::BOOKED, 'Waiting for the courier');

        self::assertTrue($this->shop->consignments->track($booked->id), 'the courier\'s words are kept');
        self::assertSame(['booked', 'Waiting for the courier'], [$this->shop->consignments->forOrder($placed->number)->shipments[0]->status, $this->shop->consignments->forOrder($placed->number)->shipments[0]->tracking]);
        self::assertSame('processing', $this->shop->orders->order($placed->number)->status, 'not shipped yet');

        $this->courier->tracking[$booked->number] = new Tracking(Tracking::ON_THE_WAY, 'At the depot');
        $this->shop->consignments->track($booked->id);
        $this->courier->tracking[$booked->number] = new Tracking(Tracking::BOOKED, 'Booked');
        $this->shop->consignments->track($booked->id);
        self::assertSame('on_the_way', $this->shop->consignments->forOrder($placed->number)->shipments[0]->status, 'a late "booked" does not take it back');
    }

    public function testADeliveryCompletesAnOrderPaidOnDeliveryAndRecordsItsPaymentInFull(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'cash_on_delivery'));
        $booked = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
        $this->courier->tracking[$booked->number] = new Tracking(Tracking::DELIVERED, 'Delivered to the customer');
        $this->shop->jobs->jobs->push(TrackConsignments::TYPE, [], (string) $booked->id);

        $order = $this->shop->orders->order($placed->number);
        self::assertSame('completed', $order->status);
        self::assertNotNull($order->paidAt);
        self::assertSame($order->total, $order->refundable, 'the cash came: it can be refunded');
    }

    public function testTheCouriersFirstScanShipsTheOrderAndADeliveryOrAReturnFollows(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'));
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
        $booked = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        self::assertSame('processing', $this->shop->orders->order($placed->number)->status, 'booked is not shipped');
        $sent = \count($this->shop->mail->emails);

        $this->shop->consignments->track($booked->id);

        self::assertSame('shipped', $this->shop->orders->order($placed->number)->status);
        self::assertStringContainsString('https://track.test/TS1', $this->shop->mail->emails[$sent]->html, 'the customer hears it left, with the tracking');

        $returned = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'));
        $this->shop->orders->changeStatus($returned->number, new ChangeOrderStatus('processing'), 7);
        $back = $this->shop->consignments->book($returned->number, new BookShipment(), 7);
        $this->courier->tracking[$back->number] = new Tracking(Tracking::RETURNED, 'Refused by the recipient');
        $this->shop->consignments->track($back->id);
        self::assertSame(['Refused by the recipient', "The courier is bringing shipment {$back->number} back."], \array_slice(array_column($this->shop->orders->order($returned->number)->notes, 'text'), -2));
    }

    public function testAnOrderForAnOfficeKeepsItsPostcodeUntilItShipsAnotherWay(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('office', 'bank_transfer', 'SOF-1'));
        $change = function (string $postcode) use ($placed): string {
            $address = new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Plovdiv', $postcode, 'BG', '+359 2 000 0000');
            try {
                $this->shop->orders->changeContact($placed->number, new ChangeOrderContact('ada@example.com', $address, $address), 7);
            } catch (RuleViolation $e) {
                return $e->errorCode;
            }

            return 'changed';
        };

        self::assertSame('orillacart_pickup_point_stale', $change('4000'), 'the office near Sofia would stay');
        self::assertSame('SOF-1', $this->shop->orders->order($placed->number)->pickupPointId);
        $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(10, 1)], $this->option('express')), 7);
        self::assertSame('changed', $change('4000'), 'to the door: the address may change');
    }

    public function testABookedOrShippedOrderKeepsItsAddressButItsPhoneAndEmailChange(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'));
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
        $booked = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        $elsewhere = new AddressData('Ada', 'Lovelace', '9 Shipka St', 'Sofia', '1000', 'BG', '+359 2 000 0000');
        $newPhone = new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 88 000 0000');

        $refused = function (AddressData $address) use ($placed): string {
            try {
                $this->shop->orders->changeContact($placed->number, new ChangeOrderContact('ada@example.com', $address, $address), 7);
            } catch (RuleViolation $e) {
                return $e->errorCode;
            }

            return 'changed';
        };
        self::assertSame('orillacart_order_shipped', $refused($elsewhere), 'the parcel is booked to the old address');
        self::assertSame('changed', $refused($newPhone));
        self::assertSame('+359 88 000 0000', $this->shop->orders->order($placed->number)->shippingAddress?->phone);

        $this->shop->consignments->cancel($booked->id, 7);
        self::assertSame('changed', $refused($elsewhere), 'once the booking is cancelled');
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('shipped'), 7);
        self::assertSame('orillacart_order_shipped', $refused(self::address()), 'nor once it shipped');
    }

    public function testAnOrderShippedByTheShopsOwnRatesHasNothingToBook(): void
    {
        $rate = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '4')]))->rates[0]->id;
        $owner = $this->cart();
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', self::address(), shippingOption: "rate:{$rate}", payment: 'bank_transfer'));

        self::assertFalse($this->shop->consignments->forOrder($placed->number)->bookable);
        $this->expectException(ShippingRuleViolation::class);
        $this->shop->consignments->book($placed->number, new BookShipment(), 7);
    }

    public function testAnOrderGoesInSeveralShipmentsAndShipsOnceNothingIsLeft(): void
    {
        $this->shop->content->add(20, 'Shade');
        $this->shop->products->save(20, new SaveProduct('10', weight: '0.5', stockMode: 'always_available'));
        $owner = $this->cart(2);
        $this->shop->cartAdding->add($owner, new AddToCart(20));
        $placed = $this->shop->placement->placeOrder($owner, $this->order('express', 'cash_on_delivery'));
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
        $left = static fn(OrderShipmentsView $shipments): array => array_map(static fn(ShippedItemView $item): array => [$item->name, $item->quantity], $shipments->left);
        self::assertSame([['Lamp', 2], ['Shade', 1]], $left($this->shop->consignments->forOrder($placed->number)));

        $first = $this->shop->consignments->book($placed->number, new BookShipment(1, [new ShipItem(0, 1)]), 7);
        self::assertSame([['Lamp', 1]], array_map(static fn($item): array => [$item->name, $item->quantity], $first->items));
        self::assertSame(['2', $placed->total], [$this->courier->booked[0]->contents->weight(), $this->courier->booked[0]->cashOnDelivery], 'one lamp; the courier collects the total with the first');
        self::assertContains('Shipment TS1 booked with Speedy, with 1 of the 3 items.', array_column($this->shop->orders->order($placed->number)->notes, 'text'));
        try {
            $this->shop->consignments->book($placed->number, new BookShipment(1, [new ShipItem(0, 2)]), 7);
            self::fail('one lamp is left');
        } catch (ShippingRuleViolation $e) {
            self::assertSame(['orillacart_nothing_to_ship', '1 of "Lamp" are left to send.'], [$e->errorCode, $e->getMessage()]);
        }
        $this->shop->consignments->track($first->id);
        self::assertSame('processing', $this->shop->orders->order($placed->number)->status, 'the rest has not gone');

        $rest = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        self::assertSame([['Lamp', 1], ['Shade', 1]], array_map(static fn($item): array => [$item->name, $item->quantity], $rest->items));
        self::assertNull($this->courier->booked[1]->cashOnDelivery, 'collected once');
        self::assertSame([], $left($this->shop->consignments->forOrder($placed->number)));
        $this->shop->consignments->track($rest->id);
        self::assertSame('shipped', $this->shop->orders->order($placed->number)->status);

        $this->courier->tracking[$first->number] = new Tracking(Tracking::DELIVERED);
        $this->shop->consignments->track($first->id);
        self::assertSame('shipped', $this->shop->orders->order($placed->number)->status, 'one parcel is still on its way');
        $this->courier->tracking[$rest->number] = new Tracking(Tracking::DELIVERED);
        $this->shop->consignments->track($rest->id);
        self::assertSame('completed', $this->shop->orders->order($placed->number)->status);
    }

    public function testTheShopSendsAShipmentItselfWithEachParcelsTrackingNumber(): void
    {
        $rate = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '4')]))->rates[0]->id;
        $placed = $this->shop->placement->placeOrder($this->cart(3), new PlaceOrder('ada@example.com', self::address(), shippingOption: "rate:{$rate}", payment: 'bank_transfer'));
        $this->shop->orderPayments->markPaidByShop($placed->number, '', 7);
        $shipments = $this->shop->consignments->forOrder($placed->number);
        self::assertSame([false, true], [$shipments->bookable, $shipments->sendable]);

        $sent = $this->shop->consignments->send($placed->number, new SendShipment('Bulgarian Post', [new SaveParcel('PS1', 'https://post.test/PS1'), new SaveParcel('PS2', 'https://post.test/PS2')], [new ShipItem(0, 2)]), 7);
        self::assertSame(['PS1', 'https://post.test/PS1', 'on_the_way', true], [$sent->number, $sent->trackingUrl, $sent->status, $sent->sentByShop]);
        self::assertSame([['number' => 'PS1', 'tracking_url' => 'https://post.test/PS1'], ['number' => 'PS2', 'tracking_url' => 'https://post.test/PS2']], $sent->parcels);
        self::assertSame('processing', $this->shop->orders->order($placed->number)->status, 'one lamp is left');
        $mails = $this->shop->mail->summary();
        self::assertSame("ada@example.com: [Lamp Shop] Follow your order #{$placed->number}", end($mails));
        self::assertSame([], $this->shop->consignments->onTheWay(), 'no courier to ask');

        $last = $this->shop->consignments->send($placed->number, new SendShipment('Bulgarian Post', [new SaveParcel('PS3')]), 7);
        self::assertSame('shipped', $this->shop->orders->order($placed->number)->status);

        $this->shop->consignments->arrived($sent->id, new ShipmentArrived(), 7);
        self::assertSame('shipped', $this->shop->orders->order($placed->number)->status);
        $this->shop->consignments->arrived($last->id, new ShipmentArrived(), 7);
        self::assertSame('completed', $this->shop->orders->order($placed->number)->status);
        $this->expectException(ShippingRuleViolation::class);
        $this->shop->consignments->arrived($last->id, new ShipmentArrived('returned'), 7);
    }

    public function testAShipmentThatCameBackLeavesItsItemsToSendAgain(): void
    {
        $rate = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '4')]))->rates[0]->id;
        $placed = $this->shop->placement->placeOrder($this->cart(), new PlaceOrder('ada@example.com', self::address(), shippingOption: "rate:{$rate}", payment: 'bank_transfer'));
        $sent = $this->shop->consignments->send($placed->number, new SendShipment('Post', [new SaveParcel('PS1')]), 7);

        $this->shop->consignments->arrived($sent->id, new ShipmentArrived('returned'), 7);

        self::assertSame([['Lamp', 1]], array_map(static fn($item): array => [$item->name, $item->quantity], $this->shop->consignments->forOrder($placed->number)->left));
        self::assertContains('Shipment PS1 came back.', array_column($this->shop->orders->order($placed->number)->notes, 'text'));
    }

    /** Design 97: the parcel from a shop in the United States to a customer in Germany, and the same inside a country. */
    public function testTheCourierIsToldWhatCustomsAsksOfAParcelThatCrossesABorder(): void
    {
        $this->courier->abroad = true;
        $this->shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'US', 'NY'));
        $this->shop->importSchemes->save(new SaveImportSchemes([new SaveImportRegistration('ioss', 'IM2760000001', '150')]));
        $this->shop->content->add(21, 'Shirt');
        $shirt = $this->shop->products->save(21, new SaveProduct('20', weight: '0.3', stockMode: 'always_available', attributes: [new SaveAttribute('Size', [new SaveOption('S')], required: true)], customsCode: '610910', originCountry: 'BG', customsDescription: 'T-shirt, cotton'));
        $small = $this->shop->products->addVariation(21, new SaveVariation([$shirt->attributes[0]->options[0]->id], '20', sku: 'SHIRT-S', stockMode: 'always_available', barcode: '96385074', partNumber: 'TS-S'));
        foreach ([22 => ['Charger', '30'], 23 => ['Cable', '10']] as $id => [$name, $price]) {
            $this->shop->content->add($id, $name);
            $this->shop->products->save($id, new SaveProduct($price, sku: strtoupper($name), weight: '0.1', stockMode: 'always_available', customsCode: '850440', originCountry: 'US', customsDescription: $name, noBarcode: true));
            $this->shop->content->identifiers[$id] = ['barcode' => '', 'partNumber' => "P-{$id}"];
        }
        $this->shop->content->add(24, 'Travel set');
        $this->shop->products->save(24, new SaveProduct('40', bundle: new SaveBundle([new SaveBundleItem(22), new SaveBundleItem(23, 2)], 'sum', '20')));

        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(21, $small->optionIds, 2))->newToken);
        $this->shop->cartAdding->add($owner, new AddToCart(24));
        $berlin = new AddressData('Ada', 'Lovelace', '1 Unter den Linden', 'Berlin', '10117', 'DE', '+49 30 000000');
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', $berlin, shippingOption: $this->option('express'), payment: 'bank_transfer'));
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);

        self::assertSame([], $this->shop->consignments->forOrder($placed->number)->customsLacking);
        $this->shop->consignments->book($placed->number, new BookShipment(1, [new ShipItem(0, 1), new ShipItem(1, 1)]), 7);
        $customs = $this->courier->booked[0]->customs;
        self::assertInstanceOf(CustomsDeclaration::class, $customs);
        self::assertSame(['ioss', 'IM2760000001', 'EUR', 'kg'], [$customs->importScheme, $customs->importNumber, $customs->currency, $customs->weightUnit]);
        self::assertEquals([
            new CustomsGoods(21, $small->id, 'Shirt – S', 1, 'T-shirt, cotton', '610910', 'BG', '20', '20', '0.3', 'SHIRT-S', 'TS-S', '96385074', false),
            new CustomsGoods(22, null, 'Charger', 1, 'Charger', '850440', 'US', '24', '24', '0.1', 'CHARGER', 'P-22', null, true),
            new CustomsGoods(23, null, 'Cable', 2, 'Cable', '850440', 'US', '8', '16', '0.1', 'CABLE', 'P-23', null, true),
        ], $customs->goods, 'one shirt of the two, and the set as its parts, its 40 shared by what each costs');
        self::assertStringNotContainsString('IM2760000001', (string) json_encode([$this->shop->logger->records, $this->shop->consignments->forOrder($placed->number)]), 'nowhere but with the courier');

        // One product says nothing: the shop is told before it books, and may book all the same.
        $this->shop->products->save(21, SaveProduct::unchanged($this->shop->products->product(21), ['customsCode' => null]));
        self::assertEquals([new CustomsLackView(21, 'Shirt – S', ['code'])], $this->shop->consignments->forOrder($placed->number)->customsLacking);
        $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        self::assertNull($this->courier->booked[1]->customs->goods[0]->customsCode ?? null);

        // From inside the EU it crosses no border.
        $this->shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG'));
        $placed = $this->shop->placement->placeOrder($this->cart(), new PlaceOrder('ada@example.com', $berlin, shippingOption: $this->option('express'), payment: 'bank_transfer'));
        $this->shop->orders->changeStatus($placed->number, new ChangeOrderStatus('processing'), 7);
        self::assertSame([], $this->shop->consignments->forOrder($placed->number)->customsLacking);
        $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        self::assertNull($this->courier->booked[2]->customs);
    }

    private function cart(int $quantity = 1): CartOwner
    {
        return new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: $quantity))->newToken);
    }

    private function option(string $service): string
    {
        return "carrier:{$this->carrier}:{$service}";
    }

    private function order(string $service, string $payment, ?string $pickupPoint = null): PlaceOrder
    {
        return new PlaceOrder('ada@example.com', self::address(), shippingOption: $this->option($service), payment: $payment, pickupPoint: $pickupPoint);
    }

    private static function address(): AddressData
    {
        return new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
    }

    public function testEachShipmentIsReportedAsItsCourierAnsweredAndOneTheCourierCannotPlaceWaitsAlone(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'));
        $first = $this->shop->consignments->book($placed->number, new BookShipment(), 7);
        $second = $this->shop->consignments->book($this->shop->placement->placeOrder($this->cart(), $this->order('express', 'bank_transfer'))->number, new BookShipment(), 7);
        $this->courier->trackingDown = $second->number;
        $job = static fn(string $id, int $consignment): QueuedJob => new QueuedJob($id, 'shipping', TrackConsignments::TYPE, (string) $consignment, [], 1, 1);

        $progress = new RecordedProgress();
        self::assertSame([], $this->shop->jobs->get(TrackConsignments::TYPE)->handle([$job('first', $first->id), $job('second', $second->id), $job('third', 999)], $progress->progress));

        self::assertSame(['first' => 'done', 'second' => 'retry', 'third' => 'done'], array_map(static fn(JobOutcome $outcome): string => $outcome->kind, $progress->outcomes), 'the first was settled before the second was asked; a shipment gone is nothing to ask about');
        self::assertStringContainsString('The tracking service is down.', $progress->outcomes['second']->error);
        self::assertSame('on_the_way', $this->shop->consignments->forOrder($placed->number)->shipments[0]->status);
    }
}

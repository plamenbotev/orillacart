<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Domain\Consignment;
use OrillaCart\Shipping\Domain\ConsignmentRepository;
use OrillaCart\Shipping\Domain\ConsignmentStatus;
use OrillaCart\Shipping\Domain\ParcelTracking;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of shipments does, MySQL's and the tests' alike (PLAN 1160): an order's shipments oldest first
 * whatever order they were saved in; the open ones a courier tracks, the least recently checked first; orders
 * found by a shipment's or a parcel's number, whatever its letter case.
 */
abstract class ConsignmentRepositoryContract extends TestCase
{
    /** Orders no shop has: the real side's rows name them with the order's key off. */
    protected const int ORDER = 999_999_160;

    abstract protected function consignments(): ConsignmentRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAnOrdersShipmentsAreOldestFirst(): void
    {
        $later = $this->booked(self::ORDER, 'CTR160-LATER', '2030-01-02 10:00:00');
        $earlier = $this->booked(self::ORDER, 'CTR160-EARLIER', '2030-01-01 10:00:00');
        $this->booked(self::ORDER + 1, 'CTR160-OTHER', '2030-01-01 09:00:00');
        $this->forget();

        self::assertSame([$earlier, $later], array_map(static fn(Consignment $shipment): int => $shipment->id(), $this->consignments()->forOrder(self::ORDER)), 'by when they were booked, not as they were saved');
        self::assertSame([], $this->consignments()->forOrder(self::ORDER + 2));
    }

    public function testTheOpenOnesACourierTracksAreTheLeastRecentlyCheckedFirst(): void
    {
        $consignments = $this->consignments();
        $checkedLast = $this->booked(self::ORDER, 'CTR160-A', '2030-01-01 10:00:00');
        $checkedFirst = $this->booked(self::ORDER, 'CTR160-B', '2030-01-01 11:00:00');
        $delivered = $this->booked(self::ORDER, 'CTR160-C', '2030-01-01 09:00:00');
        $this->inTransaction(static function () use ($consignments, $checkedLast, $delivered): void {
            $shipment = self::kept($consignments->find($checkedLast));
            $shipment->track(ConsignmentStatus::OnTheWay, 'Collected', new \DateTimeImmutable('2030-01-03 10:00:00'));
            $consignments->save($shipment);
            $shipment = self::kept($consignments->find($delivered));
            $shipment->track(ConsignmentStatus::Delivered, 'Delivered', new \DateTimeImmutable('2030-01-03 11:00:00'));
            $consignments->save($shipment);
        });
        $sentByShop = Consignment::sent(self::ORDER, 'The shop\'s van', [new ParcelTracking('CTR160-VAN')], new \DateTimeImmutable('2030-01-01 08:00:00'), [0 => 1]);
        $this->inTransaction(static fn() => $consignments->save($sentByShop));
        $booking = Consignment::booking(self::ORDER, 1, 'Courier', 'test_courier', new \DateTimeImmutable('2030-01-01 07:00:00'), [0 => 1]);
        $this->inTransaction(static fn() => $consignments->save($booking));
        $this->forget();

        $own = array_values(array_filter(array_map(static fn(Consignment $shipment): int => $shipment->id(), $consignments->open(1000)), static fn(int $id): bool => \in_array($id, [$checkedLast, $checkedFirst, $delivered, $sentByShop->id(), $booking->id()], true)));
        self::assertSame([$checkedFirst, $checkedLast], $own, 'booked or on the way with a courier, by when last checked; not delivered, not the shop\'s own, not one still being booked');
        self::assertCount(1, $consignments->open(1), 'up to the limit');
    }

    public function testOrdersAreFoundByAShipmentsOrAParcelsNumber(): void
    {
        $consignments = $this->consignments();
        $this->booked(self::ORDER, 'CTR160-MAIN', '2030-01-01 10:00:00', ['CTR160-PARCEL-ONE']);
        $this->booked(self::ORDER, 'CTR160-SECOND', '2030-01-01 11:00:00');
        $this->booked(self::ORDER + 1, 'CTR160-ELSE', '2030-01-01 11:00:00', ['CTR160-PARCEL-TWO']);
        $this->forget();

        self::assertSame([self::ORDER], $consignments->orderIdsNumbered('ctr160-main', 10), 'whatever the letter case');
        self::assertSame([self::ORDER + 1], $consignments->orderIdsNumbered('PARCEL-TWO', 10), 'a parcel\'s number');
        $both = $consignments->orderIdsNumbered('CTR160-', 10);
        sort($both);
        self::assertSame([self::ORDER, self::ORDER + 1], $both, 'each order once');
        self::assertCount(1, $consignments->orderIdsNumbered('CTR160-', 1), 'up to the limit');
        self::assertSame([], $consignments->orderIdsNumbered('CTR160_MAIN', 10), 'an underscore is a character, not a wildcard');
    }

    public function testAShipmentIsFoundUntilItIsRemoved(): void
    {
        $consignments = $this->consignments();
        $id = $this->booked(self::ORDER, 'CTR160-GONE', '2030-01-01 10:00:00', ['CTR160-GONE-1']);
        $this->forget();

        $found = self::kept($consignments->find($id));
        self::assertSame(['CTR160-GONE', ConsignmentStatus::Booked, ['CTR160-GONE-1']], [$found->number(), $found->status(), array_map(static fn(ParcelTracking $parcel): string => $parcel->number, $found->parcels())]);
        $this->inTransaction(static fn() => $consignments->remove($found));
        $this->forget();
        self::assertNull($consignments->find($id));
        self::assertSame([], $consignments->orderIdsNumbered('CTR160-GONE', 10));
    }

    /**
     * A shipment booked with a courier.
     *
     * @param list<string> $parcels
     *
     * @return int its id
     */
    private function booked(int $order, string $number, string $at, array $parcels = []): int
    {
        $consignments = $this->consignments();
        $moment = new \DateTimeImmutable($at);
        $shipment = Consignment::booking($order, 1, 'Courier', 'test_courier', $moment, [0 => 1]);
        $shipment->booked($number, null, array_map(static fn(string $parcel): ParcelTracking => new ParcelTracking($parcel), $parcels), $moment);
        $this->inTransaction(static fn() => $consignments->save($shipment));

        return $shipment->id();
    }

    /**
     * What a find gave, which the test saved: there.
     *
     * @template T of object
     *
     * @param T|null $found
     *
     * @return T
     */
    private static function kept(?object $found): object
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}

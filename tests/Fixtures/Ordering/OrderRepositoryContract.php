<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Ordering;

use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Domain\OrderSearch;
use OrillaCart\Ordering\Domain\OrderSeek;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of orders does, MySQL's and the tests' alike (PLAN 1160): what a missing order gives, the
 * finds by person, payment and status the shop's work leans on, their order, the counts that limit unpaid orders,
 * the add-ons' marks and the values the Orders screen's filters offer. The real side shares its tables with every
 * other order of the site: each test finds only what it made, by an email, a customer and a gateway of its own.
 */
abstract class OrderRepositoryContract extends TestCase
{
    /** One run's own values, so the real side's other orders are never counted. */
    private string $tag = '';
    private int $customer = 0;
    /** @var list<Order> what the test saved, for the real side to take away */
    protected array $made = [];

    abstract protected function orders(): OrderRepository;

    /** What this run's values hold, for the real side to find what it made. */
    protected function tag(): string
    {
        return $this->tag;
    }

    /**
     * Runs the work as the shop does: in a transaction.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: what the side holds in memory is read again from where it keeps it. */
    abstract protected function forget(): void;

    protected function setUp(): void
    {
        $this->tag = bin2hex(random_bytes(5));
        $this->customer = random_int(1_500_000_000, 2_000_000_000);
    }

    public function testAMissingOrderIsNone(): void
    {
        $orders = $this->orders();

        self::assertNull($orders->find(2_100_000_000));
        self::assertNull($this->inTransaction(static fn(): ?Order => $orders->find(2_100_000_000, true)), 'locked as well');
        self::assertFalse($orders->mark(2_100_000_000, 'contract'), 'no order to mark');
        self::assertSame([], $orders->idsOfPerson(null, null, 0, 10), 'no person, no orders');
    }

    public function testASavedOrderIsFoundAsItWasSavedAndLockedInATransaction(): void
    {
        $orders = $this->orders();
        $order = $this->place('ann', '12.5000', ships: true);
        $this->forget();

        $found = $orders->find($order->id());
        self::assertNotNull($found);
        self::assertSame($order->id(), $found->id());
        self::assertSame("ann.{$this->tag}@example.com", $found->email());
        self::assertSame('12.5000', $found->total()->toFixed());
        self::assertSame(OrderStatus::PendingPayment, $found->status());
        self::assertCount(1, $found->lines());
        self::assertSame("Lamp {$this->tag}", $found->lines()[0]->name());
        self::assertSame('BG', $found->shippingAddress()?->country());

        $this->forget();
        $locked = $this->inTransaction(static fn(): ?Order => $orders->find($order->id(), true));
        self::assertSame($order->id(), $locked?->id(), 'a locked read finds it too');
    }

    public function testAPersonsOrdersAreFoundByEmailWhateverItsCaseOrByAccountOldestFirst(): void
    {
        $orders = $this->orders();
        $first = $this->place('bea', '5.0000');
        $byAccount = $this->place('bea-other', '6.0000', customer: $this->customer);
        $guest = $this->place('bea', '7.0000');
        $this->place('someone', '8.0000');

        $email = strtoupper("bea.{$this->tag}") . '@example.com';
        self::assertSame([$first->id(), $guest->id()], self::ids($orders->ofPerson($email, null, 0, 10)), 'by email, its case aside');
        self::assertSame([$first->id(), $byAccount->id(), $guest->id()], self::ids($orders->ofPerson("bea.{$this->tag}@example.com", $this->customer, 0, 10)), 'by email or account');
        self::assertSame([$byAccount->id(), $guest->id()], self::ids($orders->ofPerson("bea.{$this->tag}@example.com", $this->customer, 1, 5)), 'a page of them');

        self::assertSame([$first->id(), $byAccount->id(), $guest->id()], $orders->idsOfPerson("bea.{$this->tag}@example.com", $this->customer, 0, 10));
        self::assertSame([$byAccount->id()], $orders->idsOfPerson(null, $this->customer, 0, 10), 'by account alone');
        self::assertSame([$first->id(), $guest->id()], $orders->idsOfPerson("bea.{$this->tag}@example.com", $this->customer, 0, 10, guestsOnly: true), 'only those without an account');
        self::assertSame([$guest->id()], $orders->idsOfPerson("bea.{$this->tag}@example.com", null, 1, 1));
    }

    public function testAStandingOrderIsOneNeitherCalledOffNorATest(): void
    {
        $orders = $this->orders();
        $email = "cleo.{$this->tag}@example.com";
        self::assertFalse($orders->hasStandingOrder(null, $email));

        $test = $this->place('cleo', '5.0000', change: static fn(Order $order) => $order->markAsTest());
        $cancelled = $this->place('cleo', '5.0000', change: static fn(Order $order) => $order->cancel());
        self::assertFalse($orders->hasStandingOrder(null, $email), 'a test order and a cancelled one make no customer');
        self::assertNotSame($test->id(), $cancelled->id());

        $standing = $this->place('cleo', '5.0000');
        self::assertTrue($orders->hasStandingOrder(null, strtoupper($email)), 'by who the email reaches, its case aside');
        self::assertTrue($this->inTransaction(static fn(): bool => $orders->hasStandingOrder(null, $email, current: true)), 'read as committed now, under a lock');
        try {
            $orders->hasStandingOrder(null, $email, current: true);
            self::fail('a locking read outside a transaction is refused');
        } catch (\Exception $refused) {
            self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $refused, 'a locking read outside a transaction is refused');
        }
        self::assertFalse($orders->hasStandingOrder(null, $email, $standing->id()), 'the order being priced again does not count');

        $this->place('cleo-account', '5.0000', customer: $this->customer);
        self::assertTrue($orders->hasStandingOrder($this->customer, "nobody.{$this->tag}@example.com"), 'by account');
    }

    public function testUnpaidOrdersOnHoldAreCountedByAccountAndByCallerWithTheirGatewayTestsLeftOut(): void
    {
        $orders = $this->orders();
        $gateway = "cod_{$this->tag}";
        $caller = substr("caller{$this->tag}", 0, 32);
        $onHold = static fn(Order $order) => $order->hold();
        $this->place('dan', '5.0000', customer: $this->customer, gateway: $gateway, change: $onHold);
        $this->place('dan', '5.0000', customer: $this->customer, gateway: $gateway, change: static function (Order $order) use ($caller): void {
            $order->placedByCaller($caller);
            $order->hold();
        });
        $this->place('dan', '5.0000', customer: $this->customer, gateway: $gateway, change: static function (Order $order): void {
            $order->hold();
            $order->markAsTest();
        });
        $this->place('dan', '5.0000', customer: $this->customer, gateway: "other_{$this->tag}", change: $onHold);
        $this->place('dan', '5.0000', customer: $this->customer, gateway: $gateway);
        $this->place('dan', '5.0000', customer: $this->customer, gateway: $gateway, change: static function (Order $order): void {
            $order->hold();
            $order->markPaid('paid-' . bin2hex(random_bytes(4)), new \DateTimeImmutable('2030-01-02 10:00', new \DateTimeZone('UTC')));
        });

        self::assertSame(2, $orders->countUnpaidOnHold($this->customer, [$gateway]));
        self::assertSame(3, $orders->countUnpaidOnHold($this->customer, [$gateway, "other_{$this->tag}"]));
        self::assertSame(0, $orders->countUnpaidOnHold($this->customer, []), 'no gateway, none');
        self::assertSame(1, $orders->countUnpaidOnHoldOfCaller($caller, [$gateway]));
        self::assertSame(0, $orders->countUnpaidOnHoldOfCaller($caller, []));
    }

    public function testUnpaidOrdersOnHoldPlacedInATimeAreTheirIdsInOrder(): void
    {
        $orders = $this->orders();
        $gateway = "bank_{$this->tag}";
        $onHold = static fn(Order $order) => $order->hold();
        $at = static fn(string $time): \DateTimeImmutable => new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
        $before = $this->place('eve', '5.0000', gateway: $gateway, placedAt: $at('2030-01-01 09:59:59'), change: $onHold);
        $from = $this->place('eve', '5.0000', gateway: $gateway, placedAt: $at('2030-01-01 10:00:00'), change: $onHold);
        $until = $this->place('eve', '5.0000', gateway: $gateway, placedAt: $at('2030-01-01 12:00:00'), change: $onHold);
        $this->place('eve', '5.0000', gateway: $gateway, placedAt: $at('2030-01-01 11:00:00'));

        self::assertSame([$from->id(), $until->id()], $orders->unpaidOnHold($at('2030-01-01 10:00:00'), $at('2030-01-01 12:00:00'), [$gateway]), 'both ends held in');
        self::assertSame([], $orders->unpaidOnHold($at('2030-01-01 10:00:00'), $at('2030-01-01 12:00:00'), []));
        self::assertNotSame($before->id(), $from->id());
    }

    public function testOrdersWaitingForPaymentSinceBeforeAMoment(): void
    {
        $orders = $this->orders();
        $at = static fn(string $time): \DateTimeImmutable => new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
        $early = $this->place('finn', '5.0000', placedAt: $at('2001-01-01 09:00:00'));
        $this->place('finn', '5.0000', placedAt: $at('2001-01-01 10:00:00'));
        $this->place('finn', '5.0000', placedAt: $at('2001-01-01 08:00:00'), change: static fn(Order $order) => $order->hold());

        $mine = array_values(array_filter($orders->pendingPaymentSince($at('2001-01-01 10:00:00')), fn(Order $order): bool => $order->email() === "finn.{$this->tag}@example.com"));
        self::assertSame([$early->id()], array_map(static fn(Order $order): int => $order->id(), $mine), 'only those waiting, placed strictly before');
    }

    public function testIdsAfterAreInOrderAndAsManyAsAsked(): void
    {
        $orders = $this->orders();
        $one = $this->place('gus', '5.0000');
        $two = $this->place('gus', '5.0000');
        $three = $this->place('gus', '5.0000');

        self::assertSame([$two->id(), $three->id()], $orders->idsAfter($one->id(), 2));
        self::assertSame([$three->id()], \array_slice($orders->idsAfter($two->id(), 1), 0, 1));
    }

    public function testANumberWrittenWithItsHashFindsThatOrderAlone(): void
    {
        $orders = $this->orders();
        $named = $this->place('ann', '5.0000', customer: $this->customer);
        // Another order whose email starts with that number: "#85" is order 85, not "85" somewhere in an email, an
        // address or a phone (PLAN 1222). A new shop's numbers are short, and short words are matched anywhere.
        $this->place($named->id() . 'x', '5.0000', customer: $this->customer);

        [$found] = $orders->search(new OrderSearch(text: '#' . $named->id(), customerId: $this->customer), 0, 10);
        self::assertSame([$named->id()], self::ids($found));
    }

    public function testTheSearchFindsCountsSortsAndWalksTheOrdersAlike(): void
    {
        $orders = $this->orders();
        $small = $this->place('hal', '5.0000', customer: $this->customer);
        $large = $this->place('hal', '30.0000', customer: $this->customer);
        $tie = $this->place('hal', '30.0000', customer: $this->customer);
        $test = $this->place('hal', '9.0000', customer: $this->customer, change: static fn(Order $order) => $order->markAsTest());

        [$found, $count] = $orders->search(new OrderSearch(customerId: $this->customer), 0, 10);
        self::assertSame(4, $count);
        self::assertSame([$test->id(), $tie->id(), $large->id(), $small->id()], self::ids($found), 'newest first');

        [$found, $count] = $orders->search(new OrderSearch(customerId: $this->customer, sortBy: OrderSearch::BY_TOTAL, test: false), 0, 2);
        self::assertSame(3, $count, 'counted beyond the page, test orders left out');
        self::assertSame([$tie->id(), $large->id()], self::ids($found), 'by total, then by number, the same way');

        [$found] = $orders->search(new OrderSearch(customerId: $this->customer, sortBy: OrderSearch::BY_TOTAL, ascending: true, test: false), 0, 10);
        self::assertSame([$small->id(), $large->id(), $tie->id()], self::ids($found));

        [$found] = $orders->search(new OrderSearch(text: "hal.{$this->tag}@", test: false), 0, 10);
        self::assertSame([$tie->id(), $large->id(), $small->id()], self::ids($found), 'an email as far as it is typed');
        [$found] = $orders->search(new OrderSearch(text: '#' . $large->id(), customerId: $this->customer), 0, 10);
        self::assertSame([$large->id()], self::ids($found), 'its number');
        [$found] = $orders->search(new OrderSearch(customerId: $this->customer, minTotal: Money::of('9'), maxTotal: Money::of('30'), statuses: [OrderStatus::PendingPayment]), 0, 10);
        self::assertSame([$test->id(), $tie->id(), $large->id()], self::ids($found), 'totals held in at both ends');

        $walked = [];
        $after = null;
        do {
            $batch = $orders->searchAfter(new OrderSearch(customerId: $this->customer, sortBy: OrderSearch::BY_TOTAL), $after, 3);
            $walked = [...$walked, ...self::ids($batch)];
            $after = $batch === [] ? null : $batch[array_key_last($batch)];
        } while ($batch !== []);
        self::assertSame([$tie->id(), $large->id(), $test->id(), $small->id()], $walked, 'each once, in the search\'s order');
    }

    public function testAPageIsReadFromTheOrderItGoesOnFromOrFromTheNearerEnd(): void
    {
        $orders = $this->orders();
        $placed = [];
        foreach (['5.0000', '30.0000', '12.0000', '30.0000', '7.0000', '12.0000', '9.0000'] as $total) {
            $placed[] = $this->place('kim', $total, customer: $this->customer);
        }
        $newest = array_reverse(self::ids($placed));
        $mine = new OrderSearch(customerId: $this->customer);
        $page = static fn(OrderSeek $seek, OrderSearch $search): array => $orders->searchPage($search, $seek, 3);
        $pages = static fn(OrderSearch $search, int ...$numbers): array => array_map(static fn(int $number): array => self::ids($page(OrderSeek::page($number), $search)[0]), $numbers);

        self::assertSame([\array_slice($newest, 0, 3), \array_slice($newest, 3, 3), \array_slice($newest, 6)], $pages($mine, 1, 2, 3), 'by number from either end, the short last page too');
        self::assertSame(7, $page(OrderSeek::page(3), $mine)[1]);
        self::assertSame([[]], $pages($mine, 4), 'past the last page');

        $byTotal = new OrderSearch(customerId: $this->customer, sortBy: OrderSearch::BY_TOTAL);
        [$all] = $orders->search($byTotal, 0, 10);
        $sorted = self::ids($all);
        self::assertSame([\array_slice($sorted, 0, 3), \array_slice($sorted, 3, 3), \array_slice($sorted, 6)], $pages($byTotal, 1, 2, 3), 'by total, ties by number, from either end');

        $byId = [];
        foreach ($placed as $order) {
            $byId[$order->id()] = $order;
        }
        foreach ([$mine, $byTotal, new OrderSearch(customerId: $this->customer, sortBy: OrderSearch::BY_TOTAL, ascending: true)] as $search) {
            [$all] = $orders->search($search, 0, 10);
            $sorted = self::ids($all);
            self::assertSame(\array_slice($sorted, 3, 3), self::ids($page(OrderSeek::after($byId[$sorted[2]]), $search)[0]), 'the next page, after the last shown');
            self::assertSame(\array_slice($sorted, 6), self::ids($page(OrderSeek::after($byId[$sorted[5]]), $search)[0]));
            self::assertSame(\array_slice($sorted, 3, 3), self::ids($page(OrderSeek::before($byId[$sorted[6]]), $search)[0]), 'the page before, in the list\'s order');
            self::assertSame(\array_slice($sorted, 0, 2), self::ids($page(OrderSeek::before($byId[$sorted[2]]), $search)[0]));
            self::assertSame(7, $page(OrderSeek::after($byId[$sorted[2]]), $search)[1], 'counted in all');
        }
    }

    public function testMarksAreKeptOncePerOrderAndFilterTheSearch(): void
    {
        $orders = $this->orders();
        $marked = $this->place('ida', '5.0000', customer: $this->customer);
        $this->place('ida', '5.0000', customer: $this->customer);
        $mark = "c{$this->tag}";

        self::assertTrue($this->inTransaction(static fn(): bool => $orders->mark($marked->id(), $mark)));
        self::assertTrue($this->inTransaction(static fn(): bool => $orders->mark($marked->id(), $mark)), 'marking again changes nothing');
        self::assertTrue($orders->isMarked($marked->id(), $mark));
        [$found, $count] = $orders->search(new OrderSearch(customerId: $this->customer, addOnMarks: [$mark]), 0, 10);
        self::assertSame(1, $count);
        self::assertSame($marked->id(), $found[0]->id());

        $this->inTransaction(static fn() => $orders->unmark($marked->id(), $mark));
        self::assertFalse($orders->isMarked($marked->id(), $mark));

        $this->expectException(\InvalidArgumentException::class);
        $orders->mark($marked->id(), 'Not A Mark!');
    }

    public function testWhatAPersonBoughtIsWhatTheyPaidForInOrdersNotCalledOff(): void
    {
        $orders = $this->orders();
        $paid = static fn(Order $order) => $order->markPaid('p-' . bin2hex(random_bytes(4)), new \DateTimeImmutable('2030-01-02 10:00', new \DateTimeZone('UTC')));
        $this->place('jo', '5.0000', product: 2_100_000_001, change: $paid);
        $this->place('jo', '5.0000', product: 2_100_000_002);
        $this->place('jo', '5.0000', product: 2_100_000_003, change: static function (Order $order) use ($paid): void {
            $paid($order);
            $order->markAsTest();
        });
        $this->place('jo-account', '5.0000', customer: $this->customer, product: 2_100_000_004, change: $paid);

        $all = [2_100_000_001, 2_100_000_002, 2_100_000_003, 2_100_000_004];
        self::assertSame([2_100_000_001], $orders->boughtProducts(null, strtoupper("jo.{$this->tag}@example.com"), $all));
        $bought = $orders->boughtProducts($this->customer, "jo.{$this->tag}@example.com", $all);
        sort($bought);
        self::assertSame([2_100_000_001, 2_100_000_004], $bought, 'by email or by account');
        self::assertSame([], $orders->boughtProducts($this->customer, "jo.{$this->tag}@example.com", []));
    }

    public function testCustomersOrdersAreCountedAndTheirSpendAddedUp(): void
    {
        $orders = $this->orders();
        $other = $this->customer + 1;
        $at = static fn(string $time): \DateTimeImmutable => new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
        $paid = static fn(Order $order) => $order->markPaid('p-' . bin2hex(random_bytes(4)), $at('2030-02-01 10:00'));
        $this->place('kim', '10.0000', customer: $this->customer, placedAt: $at('2030-01-01 10:00'), change: $paid);
        $this->place('kim', '2.5000', customer: $this->customer, placedAt: $at('2030-01-03 10:00'), change: $paid);
        $this->place('kim', '4.0000', customer: $this->customer, placedAt: $at('2030-01-02 10:00'));
        $this->place('kim', '99.0000', customer: $this->customer, placedAt: $at('2029-01-01 10:00'), change: static fn(Order $order) => $order->cancel());
        $this->place('kim', '50.0000', customer: $this->customer, placedAt: $at('2028-01-01 10:00'), change: static function (Order $order) use ($paid): void {
            $paid($order);
            $order->markAsTest();
        });

        self::assertSame([$this->customer => 5], $orders->countByCustomers([$this->customer, $other]), 'every order, those without left out');
        self::assertSame([], $orders->countByCustomers([]));

        $spend = $orders->spendByCustomers([$this->customer, $other], 'EUR');
        self::assertSame([$this->customer], array_keys($spend));
        self::assertSame(2, $spend[$this->customer]['paid_orders']);
        self::assertSame('12.5000', $spend[$this->customer]['paid']);
        self::assertSame('0.0000', $spend[$this->customer]['refunded']);
        self::assertSame('2030-01-01 10:00:00', $spend[$this->customer]['first']?->format('Y-m-d H:i:s'), 'called-off and test orders left out');
        self::assertSame('2030-01-03 10:00:00', $spend[$this->customer]['last']?->format('Y-m-d H:i:s'));
        self::assertSame(0, $spend[$this->customer]['first']?->getOffset(), 'in UTC');
        $other = $orders->spendByCustomers([$this->customer], 'USD')[$this->customer];
        self::assertSame([0, '0.0000', '0.0000'], [$other['paid_orders'], $other['paid'], $other['refunded']], 'another currency: nothing paid, written as an amount');
    }

    public function testTheFiltersOfferWhatOrdersUsedEvenAfterTheyGo(): void
    {
        $orders = $this->orders();
        $source = "c{$this->tag}";
        $order = $this->place('lou', '5.0000', ships: true, change: static fn(Order $order) => $order->cameFrom($source, 'shop'));

        $facets = $orders->facets();
        self::assertContains("{$source}:shop", $facets['sources']);
        self::assertContains("Carrier {$this->tag} – Express", $facets['shipping']);
        self::assertContains('BG', $facets['countries']);
        self::assertContains('EUR', $facets['currencies']);

        $id = $order->id();
        $this->inTransaction(static fn() => $orders->remove($order));
        $this->made = array_values(array_filter($this->made, static fn(Order $made): bool => $made !== $order));
        $this->forget();
        self::assertNull($orders->find($id), 'removed');
        self::assertContains("{$source}:shop", $orders->facets()['sources'], 'a value stays when its last order goes, and then finds none');
    }

    public function testChargesStillToBePricedAreCountedByTheirTaxGroup(): void
    {
        $orders = $this->orders();
        self::assertSame(0, $orders->countChargesTaxedBy(2_100_000_000), 'none taxed by a group no order uses');
    }

    /**
     * @param list<Order> $orders
     *
     * @return list<int>
     */
    private static function ids(array $orders): array
    {
        return array_map(static fn(Order $order): int => $order->id(), $orders);
    }

    /**
     * Places an order of one item, saved in a transaction as the shop saves it.
     *
     * @param (\Closure(Order): mixed)|null $change done to it before it is saved
     */
    protected function place(
        string $who,
        string $total,
        ?int $customer = null,
        ?string $gateway = 'cod',
        ?\DateTimeImmutable $placedAt = null,
        bool $ships = false,
        int $product = 2_100_000_000,
        ?\Closure $change = null,
    ): Order {
        $order = ContractOrders::one($this->tag, $who, $total, $customer, $gateway, $placedAt, $ships, $product);
        if ($change !== null) {
            $change($order);
        }
        $orders = $this->orders();
        $this->inTransaction(static fn() => $orders->save($order));
        $this->made[] = $order;

        return $order;
    }
}

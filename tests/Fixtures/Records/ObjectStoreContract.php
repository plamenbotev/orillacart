<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Records;

use OrillaCart\Records\Application\Dto\ObjectQuery;
use OrillaCart\Records\Application\Dto\StoredRecord;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordChanged;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** What every store of the add-ons' records does, the database's and the tests' alike (PLAN 1308). */
abstract class ObjectStoreContract extends TestCase
{
    use WritesNeedATransaction;

    /** A name no add-on of a site has. */
    protected const string NAME = 'contract1308';

    private const array INDEXED = ['state', 'points', 'at', 'order'];

    protected MockClock $clock;

    abstract protected function store(): ObjectStore;

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    /** The n-th order the test has in the shop. */
    abstract protected function order(int $which = 0): int;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-22 10:00:00 UTC');
    }

    public function testARecordIsReadBackAsItWasKept(): void
    {
        $kept = $this->create(['state' => 'open', 'points' => 2.5, 'tags' => ['a', 'b'], 'more' => ['x' => null]]);
        $this->forget();

        $found = $this->store()->find(self::plugin(), 'ticket', $kept->id);

        self::assertEquals($kept, $found);
        self::assertSame(['state' => 'open', 'points' => 2.5, 'tags' => ['a', 'b'], 'more' => ['x' => null]], $found?->data);
        self::assertSame('2026-12-22T10:00:00+00:00', $found->createdAt->format(\DATE_ATOM));
        self::assertNull($this->store()->find(self::plugin(), 'other', $kept->id), 'another kind');
    }

    public function testAPluginAndAnothersPartOfOneNameNeverMeet(): void
    {
        $kept = $this->create(['state' => 'open']);
        $part = RecordOwner::plugin('extensions', self::NAME);
        $this->inTransaction(fn() => $this->store()->setField(self::plugin(), 'order', $this->order(), 'gate', 'B2'));

        self::assertNull($this->store()->find($part, 'ticket', $kept->id));
        self::assertNull($this->inTransaction(fn(): ?StoredRecord => $this->store()->update($part, 'ticket', $kept->id, ['state' => 'stolen'], self::INDEXED)));
        self::assertNull($this->inTransaction(fn(): ?StoredRecord => $this->store()->increment($part, 'ticket', $kept->id, 'points', 1, self::INDEXED)));
        self::assertFalse($this->inTransaction(fn(): bool => $this->store()->delete($part, 'ticket', $kept->id)));
        self::assertSame(0, $this->store()->count($part, 'ticket', new ObjectQuery()));
        self::assertSame([], $this->store()->fieldsOf($part, 'order', $this->order()));
        $this->inTransaction(fn() => $this->store()->forgetOwner($part));
        self::assertNotNull($this->store()->find(self::plugin(), 'ticket', $kept->id));
        self::assertSame(['gate' => 'B2'], $this->store()->fieldsOf(self::plugin(), 'order', $this->order()));
    }

    public function testAChangeKeepsTheOtherFieldsAndIsRefusedFromAnOldCopy(): void
    {
        $kept = $this->create(['state' => 'open', 'points' => 1]);
        $this->clock->modify('+1 hour');
        $changed = $this->update($kept->id, ['state' => 'closed'], $kept->version);
        self::assertSame(['state' => 'closed', 'points' => 1], $changed?->data);
        self::assertSame(['2026-12-22T10:00:00+00:00', '2026-12-22T11:00:00+00:00'], [$changed->createdAt->format(\DATE_ATOM), $changed->updatedAt->format(\DATE_ATOM)]);
        self::assertGreaterThan($kept->version, $changed->version);

        try {
            $this->update($kept->id, ['state' => 'open'], $kept->version);
            self::fail('a change made from an old copy is refused');
        } catch (RecordChanged) {
        }
        $added = $this->inTransaction(fn(): ?StoredRecord => $this->store()->increment(self::plugin(), 'ticket', $kept->id, 'points', 4, self::INDEXED));
        self::assertSame(5, $added?->data['points'] ?? null);
        self::assertGreaterThan($changed->version, $added->version, 'an addition is a change too');
        self::assertSame(['state' => 'again', 'points' => 5], $this->update($kept->id, ['state' => 'again'], null)?->data, 'without a version, onto what is there now');
        self::assertNull($this->update($kept->id + 1_000_000, ['state' => 'open'], null));
    }

    public function testQueriesFilterByTheKindOfTheField(): void
    {
        $order = $this->order();
        $a = $this->create(['state' => 'Open', 'points' => 2, 'at' => '2026-12-24T10:00:00+00:00', 'order' => ['$ref' => 'order', 'id' => $order]])->id;
        $b = $this->create(['state' => 'open', 'points' => 10, 'at' => '2026-12-25T10:00:00+00:00'])->id;
        $c = $this->create(['state' => 'closed'])->id;

        self::assertSame([$a, $b], $this->ids([['state', '=', 'open', 'text']]), 'letter case aside, as the database compares');
        self::assertSame([$b], $this->ids([['points', '>', 2, 'number']]), 'a number is not compared as text');
        self::assertSame([$a, $b], $this->ids([['points', 'in', [2, 10, 11], 'number']]));
        self::assertSame([$b, $c], $this->ids([['points', 'not in', [2], 'number']]), 'what is empty is not among them');
        self::assertSame([$c], $this->ids([['points', '=', null, 'number']]));
        self::assertSame([$a, $b], $this->ids([['points', '!=', null, 'number']]));
        self::assertSame([$b], $this->ids([['at', '>=', '2026-12-25T00:00:00+00:00', 'datetime']]));
        self::assertSame([$a], $this->ids([['order', '=', ['$ref' => 'order', 'id' => $order], 'order']]));
        self::assertSame([$b, $c], $this->ids([['id', '>', $a, 'id'], ['created_at', '<=', '2026-12-22T10:00:00+00:00', 'moment']]));
        self::assertSame(2, $this->store()->count(self::plugin(), 'ticket', new ObjectQuery([['state', '=', 'open', 'text']], limit: 1)), 'how many match, not a page of them');
    }

    public function testPagesGoOnWhereTheLastOneEnded(): void
    {
        $ids = [];
        foreach ([3, null, 1, 3, 2] as $points) {
            $ids[] = $this->create(['points' => $points])->id;
        }
        foreach ([[false, [1, 2, 4, 0, 3]], [true, [3, 0, 4, 2, 1]]] as [$descending, $order]) {
            $seen = [];
            $cursor = null;
            do {
                $page = $this->store()->page(self::plugin(), 'ticket', new ObjectQuery(orderBy: 'points', descending: $descending, limit: 2, cursor: $cursor));
                self::assertSame($page['next'] !== null, $page['has_more']);
                array_push($seen, ...array_map(static fn(StoredRecord $record): int => $record->id, $page['records']));
                $cursor = $page['next'] === null ? null : ObjectQuery::cursorOf($page['next'], 'points');
            } while ($cursor !== null);
            self::assertSame(array_map(static fn(int $n): int => $ids[$n], $order), $seen, 'what is empty first, then by id');
        }
    }

    public function testRecordsKeptBeforeAnIndexAreFoundOnceIndexed(): void
    {
        $id = $this->inTransaction(fn(): StoredRecord => $this->store()->create(self::plugin(), 'ticket', ['state' => 'open'], []))->id;
        self::assertSame([], $this->ids([['state', '=', 'open', 'text']]));

        self::assertSame(1, $this->inTransaction(fn(): int => $this->store()->reindex(self::plugin(), 'ticket', ['state'])));
        self::assertSame(0, $this->inTransaction(fn(): int => $this->store()->reindex(self::plugin(), 'ticket', ['state'])));
        self::assertSame([$id], $this->ids([['state', '=', 'open', 'text']]));
    }

    public function testWhatIsNotInTheShopIsNotNamed(): void
    {
        $this->expectException(RecordRefused::class);
        $this->create(['order' => ['$ref' => 'order', 'id' => 999_999_999]]);
    }

    public function testFieldsOnTheShopsRecordsAreSetReadAndCleared(): void
    {
        [$one, $two] = [$this->order(), $this->order(1)];
        $this->inTransaction(function () use ($one, $two): void {
            $this->store()->setField(self::plugin(), 'order', $one, 'gate', 'A1');
            $this->store()->setField(self::plugin(), 'order', $one, 'gate', 'B2');
            $this->store()->setField(self::plugin(), 'order', $one, 'seats', [1, 2]);
            $this->store()->setField(self::plugin(), 'order', $two, 'gate', 'C3');
        });
        $this->forget();

        self::assertEquals([$one => ['gate' => 'B2', 'seats' => [1, 2]], $two => ['gate' => 'C3']], $this->store()->fieldsOfMany(self::plugin(), 'order', [$one, $two]));
        $this->inTransaction(fn() => $this->store()->setField(self::plugin(), 'order', $one, 'gate', null));
        self::assertSame(['seats' => [1, 2]], $this->store()->fieldsOf(self::plugin(), 'order', $one));
        self::assertSame([], $this->store()->fieldsOf(self::plugin(), 'product', $one), 'another kind of record');
        self::assertSame(['C3', null], $this->inTransaction(fn(): array => [$this->store()->lockedField(self::plugin(), 'order', $two, 'gate'), $this->store()->lockedField(self::plugin(), 'order', $one, 'gate')]));
        self::assertTrue($this->store()->exists('order', $one));
        self::assertFalse($this->store()->exists('product', 999_999_999));
    }

    public function testOneFieldIsReadOfManyRecordsAPageAtATime(): void
    {
        [$one, $two] = [$this->order(), $this->order(1)];
        $this->inTransaction(function () use ($one, $two): void {
            foreach ([$two, $one] as $order) {
                $this->store()->setField(self::plugin(), 'order', $order, 'gate', 'B2');
                $this->store()->setField(self::plugin(), 'order', $order, 'seats', 3);
            }
        });
        $this->forget();
        $kept = [$one => 'B2', $two => 'B2'];
        ksort($kept);
        [$first, $last] = array_keys($kept);

        self::assertSame($kept, $this->store()->fieldAfter(self::plugin(), 'order', 'gate', 0, 500));
        self::assertSame([$first => 'B2'], $this->store()->fieldAfter(self::plugin(), 'order', 'gate', 0, 1));
        self::assertSame([$last => 'B2'], $this->store()->fieldAfter(self::plugin(), 'order', 'gate', $first, 1));
        self::assertSame([], $this->store()->fieldAfter(self::plugin(), 'order', 'gate', $last, 1));
        self::assertSame([], $this->store()->fieldAfter(self::plugin(), 'product', 'gate', 0, 1), 'another kind of record');
    }

    public function testWhatIsKeptOfAPersonIsFoundAndForgotten(): void
    {
        $order = $this->order();
        $customer = 987_651_308;
        $naming = $this->create(['order' => ['$ref' => 'order', 'id' => $this->order(1)], 'moved' => ['$ref' => 'order', 'id' => $order]], [...self::INDEXED, 'moved'])->id;
        $theirs = $this->create(['who' => ['$ref' => 'customer', 'id' => $customer]], ['who'])->id;
        $others = $this->create(['email' => 'contract.1308@example.com'])->id;
        $this->inTransaction(function () use ($order, $customer): void {
            $this->store()->setField(self::plugin(), 'order', $order, 'gate', 'A1');
            $this->store()->setField(self::plugin(), 'customer', $customer, 'tier', 'gold');
        });

        self::assertSame([$naming], array_column($this->store()->ofOrders(self::plugin(), [$order]), 'id'), 'by any field that names the order');
        self::assertSame([$theirs], array_column($this->store()->ofCustomer(self::plugin(), $customer), 'id'));
        self::assertContains(self::plugin()->key(), array_map(static fn(RecordOwner $owner): string => $owner->key(), $this->store()->owners()));

        $this->inTransaction(function () use ($order, $customer): void {
            $this->store()->forgetOrder($order);
            $this->store()->forgetCustomer($customer);
        });
        $this->forget();

        self::assertSame([$others], array_column($this->store()->all(self::plugin()), 'id'), 'one that names nobody by a reference is its owner\'s to forget');
        self::assertSame([[], []], [$this->store()->fieldsOf(self::plugin(), 'order', $order), $this->store()->fieldsOf(self::plugin(), 'customer', $customer)]);
    }

    public function testARecordIsHeldOnlyInATransaction(): void
    {
        $id = $this->create(['state' => 'open', 'points' => 1])->id;

        $moved = $this->inTransaction(function () use ($id): ?StoredRecord {
            $held = $this->store()->find(self::plugin(), 'ticket', $id, true);
            self::assertNotNull($held);
            self::assertSame(1, $held->data['points'] ?? null);

            return $this->store()->update(self::plugin(), 'ticket', $id, ['state' => 'closed'], self::INDEXED, $held->version);
        });

        self::assertSame('closed', $moved?->data['state'] ?? null);
        self::assertNull($this->inTransaction(fn(): ?StoredRecord => $this->store()->find(self::plugin(), 'other', $id, true)));
    }

    public function testATurnIsTakenOnlyInATransactionAndAsOftenAsAsked(): void
    {
        $id = $this->inTransaction(function (): int {
            $this->store()->takeTurn(self::plugin(), 'ticket');
            $this->store()->takeTurn(self::plugin(), 'ticket');

            return $this->store()->create(self::plugin(), 'ticket', ['state' => 'open'], self::INDEXED)->id;
        });
        self::assertNotNull($this->store()->find(self::plugin(), 'ticket', $id));

        $this->expectException(\LogicException::class);
        $this->store()->takeTurn(self::plugin(), 'ticket');
    }

    public function testAWriteOutsideATransactionIsRefused(): void
    {
        $id = $this->create(['state' => 'open', 'points' => 1])->id;
        self::assertRefusedOutsideATransaction([
            'an addition' => fn(): ?StoredRecord => $this->store()->increment(self::plugin(), 'ticket', $id, 'points', 1, self::INDEXED),
            'a field held' => fn(): mixed => $this->store()->lockedField(self::plugin(), 'order', $this->order(), 'gate'),
            'an owner forgotten' => fn() => $this->store()->forgetOwner(self::plugin()),
        ]);
    }

    protected static function plugin(): RecordOwner
    {
        return RecordOwner::plugin(self::NAME);
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $indexed
     */
    private function create(array $data, array $indexed = self::INDEXED): StoredRecord
    {
        return $this->inTransaction(fn(): StoredRecord => $this->store()->create(self::plugin(), 'ticket', $data, $indexed));
    }

    /** @param array<string, mixed> $data */
    private function update(int $id, array $data, ?int $version): ?StoredRecord
    {
        return $this->inTransaction(fn(): ?StoredRecord => $this->store()->update(self::plugin(), 'ticket', $id, $data, self::INDEXED, $version));
    }

    /**
     * @param list<array{string, string, mixed, string}> $where
     *
     * @return list<int>
     */
    private function ids(array $where): array
    {
        return array_map(static fn(StoredRecord $record): int => $record->id, $this->store()->query(self::plugin(), 'ticket', new ObjectQuery($where)));
    }
}

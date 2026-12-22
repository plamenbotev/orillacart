<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Extension\Data\ChangedMeanwhile;
use OrillaCart\Extension\Data\Field;
use OrillaCart\Extension\Data\KeptObject;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Search\Application\IndexProducts;
use OrillaCart\Tests\Fixtures\Records\Appointment;
use OrillaCart\Tests\Fixtures\Records\BookingsStore;
use OrillaCart\Tests\Fixtures\Records\StoreShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a PHP plugin keeps in the shop's store (design 84, PLAN 1308). */
final class PluginStoreTest extends TestCase
{
    private StoreShop $shop;
    private Store $store;

    protected function setUp(): void
    {
        $this->shop = new StoreShop();
        $this->store = $this->shop->open(BookingsStore::declaration());
    }

    public function testAnObjectOfTheAddOnsClassIsKeptAndGivenBack(): void
    {
        $appointments = $this->store->objectsOf(Appointment::class);
        $made = new Appointment(new \DateTimeImmutable('2026-12-24 12:00', new \DateTimeZone('Europe/Sofia')), 71, 2, extras: ['Tea'], customer: $this->shop->customer);
        $made->note = 'By the window';

        $kept = $appointments->create($made);

        $found = $appointments->find($kept->id);
        self::assertInstanceOf(Appointment::class, $found?->data);
        self::assertEquals($kept, $found);
        self::assertSame('2026-12-24T10:00:00+00:00', $found->data->startsAt->format(\DATE_ATOM), 'the same moment, in UTC');
        self::assertSame([71, 2, 'new', ['Tea'], 'By the window', $this->shop->customer], [$found->data->order, $found->data->seats, $found->data->state, $found->data->extras, $found->data->note, $found->data->customer]);
        self::assertSame('UTC', $found->createdAt->getTimezone()->getName());

        $moved = $appointments->update($found, ['state' => 'moved', 'order' => null]);
        self::assertSame(['moved', null, 2], [$moved->data->state, $moved->data->order, $moved->data->seats], 'the fields not given stay');
        $moved->data->state = 'done';
        self::assertSame('done', $appointments->update($moved, $moved->data)->data->state);
        self::assertTrue($appointments->delete($kept->id));
        self::assertFalse($appointments->delete($kept->id));
        self::assertNull($appointments->find($kept->id));
    }

    public function testAChangeToAnOldCopyIsRefused(): void
    {
        $appointments = $this->store->objectsOf(Appointment::class);
        $kept = $appointments->create(new Appointment(new \DateTimeImmutable('2026-12-24')));
        $appointments->update($kept, ['state' => 'moved']);

        try {
            $appointments->update($kept, ['state' => 'done']);
            self::fail('it was changed since');
        } catch (ChangedMeanwhile) {
            self::assertSame('moved', $appointments->find($kept->id)?->data->state);
        }
        $appointments->delete($kept->id);
        $this->expectException(ChangedMeanwhile::class);
        $appointments->update($kept, ['state' => 'done']);
    }

    public function testObjectsAreFoundSortedAndPaged(): void
    {
        $appointments = $this->store->objectsOf(Appointment::class);
        foreach ([['2026-12-26', 1], ['2026-12-24', 3], ['2026-12-25', 2], ['2026-12-20', 9]] as [$day, $seats]) {
            $appointments->create(new Appointment(new \DateTimeImmutable($day), 71, $seats));
        }
        $query = new ObjectQuery(['startsAt >=' => new \DateTimeImmutable('2026-12-24'), 'order' => 71, 'state in' => ['new', 'moved'], 'customer' => null], '-startsAt', 2);

        $page = $appointments->query($query);
        self::assertSame([1, 2], array_map(static fn(KeptObject $one): int => $one->data->seats, $page->objects));
        self::assertNotNull($page->next);
        $last = $appointments->query(new ObjectQuery($query->where, $query->orderBy, $query->limit, $page->next));
        self::assertSame([3], array_map(static fn(KeptObject $one): int => $one->data->seats, $last->objects));
        self::assertNull($last->next);
        self::assertSame(3, $appointments->count($query->where));
        self::assertSame(4, $appointments->count());
    }

    /** @return iterable<string, array{ObjectQuery, string}> */
    public static function badQueries(): iterable
    {
        yield 'a field that is not indexed' => [new ObjectQuery(['note' => 'x']), 'not indexed'];
        yield 'an order by one' => [new ObjectQuery(orderBy: 'note'), 'not indexed'];
        yield 'a comparison there is not' => [new ObjectQuery(['seats LIKE' => 1]), 'not a comparison'];
        yield 'a text for a number' => [new ObjectQuery(['seats' => '2']), 'takes a number'];
        yield 'a text for a date' => [new ObjectQuery(['startsAt >' => '2026-12-24']), 'DateTimeImmutable'];
        yield 'too many' => [new ObjectQuery(limit: 201), '1 to 200'];
        yield 'a page of another order' => [new ObjectQuery(after: 'bm90IG9uZQ'), 'after'];
    }

    #[DataProvider('badQueries')]
    public function testAQueryTheStoreCannotAnswerIsRefused(ObjectQuery $query, string $why): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($why);
        $this->store->objectsOf(Appointment::class)->query($query);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badValues(): iterable
    {
        yield 'a field not declared' => [['colour' => 'red'], 'no field "colour"'];
        yield 'another kind' => [['note' => 5], 'takes a text'];
        yield 'too long' => [['note' => str_repeat('я', 2001)], 'up to 2000 characters'];
        yield 'not UTF-8' => [['note' => "\xff"], 'UTF-8'];
        yield 'not a choice' => [['state' => 'lost'], 'one of: new, moved, done'];
        yield 'a decimal where the class has an int' => [['seats' => 1.5], 'whole number'];
        yield 'empty where the class is never' => [['state' => null], 'never empty'];
        yield 'too large' => [['seats' => 10 ** 15], 'below'];
        yield 'an order that is not there' => [['order' => 99], 'no order 99'];
        yield 'a customer who is not there' => [['customer' => 99], 'no customer 99'];
        yield 'an object in a list' => [['extras' => [new \stdClass()]], 'plain values'];
        yield 'a name of the store\'s own' => [['extras' => [['$ref' => 'order']]], 'begins with a $'];
        yield 'a list too long' => [['extras' => [str_repeat('x', 65536)]], '65536 bytes'];
        yield 'a map for a list' => [['extras' => ['a' => 1]], 'takes a list'];
        yield 'a year the database cannot keep' => [['startsAt' => new \DateTimeImmutable('0999-01-01')], '1000 to 9999'];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('badValues')]
    public function testAValueTheFieldDoesNotTakeIsRefusedAndNothingIsSaved(array $values, string $why): void
    {
        $appointments = $this->store->objectsOf(Appointment::class);
        $kept = $appointments->create(new Appointment(new \DateTimeImmutable('2026-12-24')));

        try {
            $appointments->update($kept, ['note' => 'changed', ...$values]);
            self::fail('it is refused');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($why, $e->getMessage());
        }
        self::assertEquals($kept, $appointments->find($kept->id));
    }

    public function testObjectsWithoutAClassAreValuesByField(): void
    {
        $counters = $this->store->objects('counter');
        $kept = $counters->create(['key' => 'visits']);
        self::assertSame(['key' => 'visits', 'count' => null], $kept->data);

        self::assertSame(3, $counters->increment($kept->id, 'count', 3)?->data['count'] ?? null);
        self::assertSame(2, $counters->increment($kept->id, 'count', -1)?->data['count'] ?? null);
        self::assertNull($counters->increment($kept->id + 1, 'count'));
        try {
            $counters->increment($kept->id, 'count', \INF);
            self::fail('more than the store keeps');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $counters->find($kept->id)?->data['count'] ?? null, 'taken back');
        }
        $this->expectException(\InvalidArgumentException::class);
        $counters->increment($kept->id, 'key');
    }

    public function testASumTheClassCannotHoldIsTakenBack(): void
    {
        $appointments = $this->store->objectsOf(Appointment::class);
        $kept = $appointments->create(new Appointment(new \DateTimeImmutable('2026-12-24')));
        try {
            $appointments->increment($kept->id, 'seats', 0.5);
            self::fail('seats are whole');
        } catch (\InvalidArgumentException) {
            self::assertSame(1, $appointments->find($kept->id)?->data->seats);
        }
    }

    public function testAnObjectIsAskedForAsItWasDeclared(): void
    {
        $this->expectException(\LogicException::class);
        $this->store->objects('appointment');
    }

    public function testAnObjectKeptBeforeAFieldWasAddedHasItsDefault(): void
    {
        $before = new ObjectType('appointment', \array_slice(BookingsStore::appointment()->fields, 0, 6));
        $old = $this->shop->stores->open(new StoreDeclaration('older', 'older.php', 'Older', objects: [$before]))->objects('appointment')->create(['startsAt' => new \DateTimeImmutable('2026-12-24'), 'seats' => 4, 'state' => 'new', 'extras' => []]);

        $now = $this->shop->stores->open(new StoreDeclaration('older', 'older.php', 'Older', objects: [BookingsStore::appointment()]))->objectsOf(Appointment::class)->find($old->id);

        self::assertSame([4, ''], [$now?->data->seats, $now?->data->note]);
    }

    public function testOneChangeIsSavedWithTheTransactionItIsPartOf(): void
    {
        $counters = $this->store->objects('counter');
        try {
            $this->shop->shop->transactions->run(function () use ($counters): never {
                $counters->create(['key' => 'dropped']);
                $this->store->setFields(ShopRecord::Order, 71, ['gate' => 'A1']);

                throw new \RuntimeException('It went wrong after.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(0, $counters->count());
        self::assertNull($this->store->fields(ShopRecord::Order, 71)['gate']);
    }

    public function testFieldsOnTheShopsRecordsAreSetTogetherOrNotAtAll(): void
    {
        $at = new \DateTimeImmutable('2026-12-24 10:00 UTC');
        $this->store->setFields(ShopRecord::Order, 71, ['gate' => 'B2', 'bookedAt' => $at]);
        self::assertEquals(['gate' => 'B2', 'bookedAt' => $at, 'reminded' => null, 'reference' => null], $this->store->fields(ShopRecord::Order, 71));

        foreach ([['gate' => 'C3', 'reminded' => 'yes'], ['gate' => 'C3', 'room' => 'Blue']] as $values) {
            try {
                $this->store->setFields(ShopRecord::Order, 71, $values);
                self::fail('one of them is wrong');
            } catch (\InvalidArgumentException) {
                self::assertSame('B2', $this->store->fields(ShopRecord::Order, 71)['gate']);
            }
        }
        $this->store->setFields(ShopRecord::Order, 71, ['gate' => null]);
        self::assertNull($this->store->fields(ShopRecord::Order, 71)['gate']);
        foreach ([[ShopRecord::Order, 99, ['gate' => 'A']], [ShopRecord::Customer, 99, ['favourites' => []]]] as [$record, $id, $values]) {
            try {
                $this->store->setFields($record, $id, $values);
                self::fail('there is no such record');
            } catch (\InvalidArgumentException) {
            }
        }
        self::assertSame(0, $this->shop->jobs->jobs->pending(IndexProducts::TYPE));
    }

    public function testANumberOnARecordIsAddedToAndTakenFrom(): void
    {
        self::assertSame(3, $this->store->increment(ShopRecord::Product, 12, 'gifts', 3), 'one not set counts from 0');
        self::assertSame(1, $this->store->increment(ShopRecord::Product, 12, 'gifts', -2));
        self::assertSame(2, $this->store->increment(ShopRecord::Product, 12, 'gifts'));
        self::assertSame(2, $this->store->fields(ShopRecord::Product, 12)['gifts']);
        foreach ([[12, 'room'], [12, 'none'], [99, 'gifts']] as [$product, $field]) {
            try {
                $this->store->increment(ShopRecord::Product, $product, $field);
                self::fail('nothing to add to');
            } catch (\InvalidArgumentException) {
            }
        }
    }

    public function testAFieldShoppersFilterByPutsTheProductInTheSearchQueue(): void
    {
        $this->store->setFields(ShopRecord::Product, 12, ['room' => 'Blue']);

        self::assertSame(1, $this->shop->jobs->jobs->pending(IndexProducts::TYPE));
    }

    public function testAPartKeepsItsOwnApartAndIsForgottenAlone(): void
    {
        $ticket = new ObjectType('ticket', [new Field('subject', Kind::Text, longest: 5000), new Field('fee', Kind::Money, indexed: true), new Field('due', Kind::Day, indexed: true), new Field('reference', Kind::Number)]);
        $one = $this->store->part(new StorePart('one', 'One', [new RecordField(ShopRecord::Order, 'gate', Kind::Text, 'Gate')], [$ticket]));
        $other = $this->store->part(new StorePart('other', 'Other', objects: [$ticket]));
        $long = str_repeat('я', 3000);
        $kept = $one->objects('ticket')->create(['subject' => $long, 'fee' => ['amount' => '9.00', 'currency' => 'EUR'], 'due' => '2026-12-24', 'reference' => 10 ** 17]);
        $one->objects('ticket')->create(['fee' => ['amount' => '12.50', 'currency' => 'BGN']]);
        $one->setFields(ShopRecord::Order, 71, ['gate' => 'A1']);

        self::assertSame(['subject' => $long, 'fee' => ['amount' => '9.00', 'currency' => 'EUR'], 'due' => '2026-12-24', 'reference' => 10 ** 17], $one->objects('ticket')->find($kept->id)?->data);
        self::assertSame(['12.50', '9.00'], array_map(static fn(KeptObject $found): mixed => \is_array($found->data['fee']) ? $found->data['fee']['amount'] : null, $one->objects('ticket')->query(new ObjectQuery(orderBy: '-fee'))->objects), 'by the amount, not as text');
        self::assertSame(1, $one->objects('ticket')->count(['fee >' => '10']));
        self::assertSame(1, $one->objects('ticket')->count(['due <=' => '2026-12-24']));
        self::assertNull($other->objects('ticket')->find($kept->id));
        self::assertNull($this->store->fields(ShopRecord::Order, 71)['gate']);
        self::assertCount(2, $one->all());

        $theirs = $other->objects('ticket')->create(['subject' => 'Theirs', 'fee' => ['amount' => '3', 'currency' => null]]);
        self::assertSame(['amount' => '3', 'currency' => null], $theirs->data['fee'], 'an amount of no said currency');
        $one->forget();

        self::assertSame([], $one->all());
        self::assertNull($one->fields(ShopRecord::Order, 71)['gate']);
        self::assertNotNull($other->objects('ticket')->find($theirs->id));
        $this->expectException(\LogicException::class);
        $one->part(new StorePart('more', 'More'));
    }

    public function testAPartIndexesWhatItKeptBefore(): void
    {
        $this->store->part(new StorePart('one', 'One', objects: [new ObjectType('ticket', [new Field('state', Kind::Text)])]))->objects('ticket')->create(['state' => 'open']);
        $one = $this->store->part(new StorePart('one', 'One', objects: [new ObjectType('ticket', [new Field('state', Kind::Text, indexed: true)])]));
        self::assertSame(0, $one->objects('ticket')->count(['state' => 'open']));

        self::assertSame(1, $one->index());

        self::assertSame(1, $one->objects('ticket')->count(['state' => 'open']));
        self::assertSame(0, $one->index());
    }

    public function testAnObjectHeldInATransactionIsChangedWhoeverReadItBefore(): void
    {
        $counters = $this->store->objects('counter');
        $id = $counters->create(['key' => 'a', 'count' => 1])->id;
        $counters->increment($id, 'count', 4);

        $this->shop->shop->transactions->run(static function () use ($counters, $id): void {
            $held = $counters->locked($id);
            self::assertNotNull($held);
            $counters->update($held, ['key' => 'b']);
            self::assertNull($counters->locked(999));
        });

        self::assertSame(['key' => 'b', 'count' => 5], $counters->find($id)?->data);
        $this->expectException(\LogicException::class);
        $counters->locked($id);
    }

    public function testAnotherAddOnOfTheSameObjectsSeesNothing(): void
    {
        $id = $this->store->objects('counter')->create(['key' => 'mine'])->id;
        $other = $this->shop->open(BookingsStore::declaration(name: 'others'));

        self::assertNull($other->objects('counter')->find($id));
        self::assertSame(0, $other->objects('counter')->count());
        self::assertSame(['bookings1308'], array_map(static fn(RecordOwner $owner): string => $owner->name, $this->shop->records->owners()));
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function classesThatDoNotFit(): iterable
    {
        yield 'no such property' => [new class {
            public ?int $order = null;
        }::class, 'no public property "note"'];
        yield 'another type' => [new class {
            public ?int $order = null;
            public int $note = 1;
        }::class, 'another type'];
        yield 'one more property' => [new class {
            public ?int $order = null;
            public string $note = '';
            public string $more = '';
        }::class, '"more"'];
        yield 'a constructor that asks for something else' => [new class ('x') {
            public ?int $order = null;
            public string $note = '';
            public function __construct(string $what)
            {
                $this->note = $what;
            }
        }::class, '"what"'];
        yield 'one only the class could set' => [new class {
            public ?int $order = null;
            public private(set) string $note = '';
        }::class, 'only its constructor'];
        yield 'one that is not made' => [\FilterIterator::class, 'cannot be made'];
        yield 'an interface' => [\Countable::class, 'there is not'];
    }

    /** @param class-string $class */
    #[DataProvider('classesThatDoNotFit')]
    public function testAClassThatDoesNotFitItsFieldsIsRefusedWhenItRegisters(string $class, string $why): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($why);
        $this->shop->stores->open(new StoreDeclaration('wrong', 'wrong.php', 'Wrong', objects: [new ObjectType('thing', [new Field('order', Kind::Order), new Field('note', Kind::Text)], $class)]));
    }

    /** @return iterable<string, array{\Closure(): object}> */
    public static function badDeclarations(): iterable
    {
        yield 'a name with a dash' => [static fn(): object => new StoreDeclaration('my-store', 'a.php', 'A')];
        yield 'a line after the name' => [static fn(): object => new StoreDeclaration("store\n", 'a.php', 'A')];
        yield 'no title' => [static fn(): object => new StoreDeclaration('store', 'a.php', ' ')];
        yield 'one object twice' => [static fn(): object => new StoreDeclaration('store', 'a.php', 'A', objects: [new ObjectType('a', [new Field('x', Kind::Text)]), new ObjectType('a', [new Field('y', Kind::Text)])])];
        yield 'one field twice, but for a letter\'s case' => [static fn(): object => new ObjectType('a', [new Field('startsAt', Kind::Date), new Field('startsat', Kind::Date)])];
        yield 'the store\'s own id' => [static fn(): object => new Field('id', Kind::Number)];
        yield 'a choice of nothing' => [static fn(): object => new Field('state', Kind::Choice)];
        yield 'an indexed list' => [static fn(): object => new Field('extras', Kind::List, indexed: true)];
        yield 'an order on an order' => [static fn(): object => new RecordField(ShopRecord::Order, 'other', Kind::Order, 'Other')];
        yield 'a part with a dash' => [static fn(): object => new StorePart('my-part', 'A')];
        yield 'a text of no length' => [static fn(): object => new Field('note', Kind::Text, longest: 0)];
        yield 'a filter on orders' => [static fn(): object => new RecordField(ShopRecord::Order, 'gate', Kind::Text, 'Gate', filter: 'Gate')];
    }

    /** @param \Closure(): object $declare */
    #[DataProvider('badDeclarations')]
    public function testADeclarationThatCannotHoldIsRefused(\Closure $declare): void
    {
        $this->expectException(\LogicException::class);
        $declare();
    }
}

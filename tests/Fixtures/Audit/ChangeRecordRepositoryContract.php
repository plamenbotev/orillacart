<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Audit;

use OrillaCart\Audit\Domain\ChangeRecord;
use OrillaCart\Audit\Domain\ChangeRecordRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the change log does, MySQL's and the tests' alike (PLAN 1160): the records of an area or a
 * person newest first a page at a time with how many match, the areas changed by name as the collation orders
 * them, what was sent replaced in the records of some routes and in those that name an email, the old ones taken
 * away, and every change in one of the shop's transactions.
 */
abstract class ChangeRecordRepositoryContract extends TestCase
{
    /** Areas and routes no shop has. */
    protected const string AREA = 'contract-1160 ';
    protected const string PATH = '/contract-1160';
    /** People no site has. */
    protected const int USER = 999_116_400;

    abstract protected function changeRecords(): ChangeRecordRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testTheRecordsOfAnAreaOrAPersonNewestFirstAPageAtATime(): void
    {
        $first = $this->saved('orders', self::USER, '/orders/1', '2030-01-01 10:00:00');
        $second = $this->saved('orders', self::USER + 1, '/orders/2', '2030-01-01 11:00:00');
        $third = $this->saved('orders', self::USER, '/orders/3', '2030-01-01 11:00:00');
        $older = $this->saved('orders', self::USER, '/orders/4', '2030-01-01 09:00:00');
        $this->saved('Products', self::USER, '/products/1', '2030-01-01 12:00:00');
        $this->forget();
        $records = $this->changeRecords();

        [$page, $count] = $records->search(self::AREA . 'orders', null, 0, 10);
        self::assertSame([[$third, $second, $first, $older], 4], [self::ids($page), $count], 'newest first, the later of the same moment first');
        [$page, $count] = $records->search(self::AREA . 'orders', self::USER, 1, 2);
        self::assertSame([[$first, $older], 3], [self::ids($page), $count], 'the person\'s, the second page, and how many match');
        $found = $page[0];
        self::assertSame([self::USER, 'Ann', self::AREA . 'orders', 'PATCH /orders/(?P<id>\d+)', self::PATH . '/orders/1', ['status' => 'completed'], '2030-01-01 10:00:00', 'api_key', 'Robot'], [$found->userId(), $found->userName(), $found->area(), $found->route(), $found->path(), $found->values(), $found->madeAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $found->via(), $found->keyName()]);
        [$page, $count] = $records->search(null, self::USER + 1, 0, 10);
        self::assertSame([[$second], 1], [self::ids($page), $count], 'a person\'s in every area');
        self::assertSame([[], 0], $records->search(self::AREA . 'coupons', null, 0, 10));
    }

    public function testTheAreasChangedByNameAsTheCollationOrdersThem(): void
    {
        foreach (['orders', 'Products', 'coupons', 'orders'] as $area) {
            $this->saved($area, self::USER, '/x', '2030-01-01 10:00:00');
        }
        $this->forget();

        $own = array_values(array_filter($this->changeRecords()->areas(), static fn(string $area): bool => str_starts_with($area, self::AREA)));
        self::assertSame([self::AREA . 'coupons', self::AREA . 'orders', self::AREA . 'Products'], $own, 'each once, letter case aside');
    }

    public function testWhatWasSentIsReplacedOnTheRoutesAndWhereAnEmailIsNamed(): void
    {
        $order = $this->saved('orders', self::USER, '/orders/12', '2030-01-01 10:00:00');
        $note = $this->saved('orders', self::USER, '/orders/12/notes', '2030-01-01 10:00:00');
        $other = $this->saved('orders', self::USER, '/orders/123', '2030-01-01 10:00:00');
        $named = $this->saved('customers', self::USER, '/customers/5', '2030-01-01 10:00:00', ['note' => 'Write to Contract-1160@Example.com today']);
        $longer = $this->saved('customers', self::USER, '/customers/6', '2030-01-01 10:00:00', ['email' => 'john.contract-1160@example.com']);
        $this->forget();
        $records = $this->changeRecords();
        [$loaded] = $records->search(self::AREA . 'orders', null, 0, 10);

        $changed = $this->inTransaction(static fn(): int => $records->replaceValues([self::PATH . '/orders/12'], ' contract-1160@example.com ', ['erased' => true]));

        self::assertSame(3, $changed, 'the route, those below it, and the record naming the email');
        [$page] = $records->search(null, self::USER, 0, 10);
        $values = array_combine(self::ids($page), array_map(static fn(ChangeRecord $record): array => $record->values(), $page));
        self::assertSame(['erased' => true], $values[$order], 'the loaded copy too');
        self::assertSame([['erased' => true], ['erased' => true]], [$values[$note], $values[$named]]);
        self::assertSame([['status' => 'completed'], ['email' => 'john.contract-1160@example.com']], [$values[$other], $values[$longer]], 'not a route that only starts alike, nor a longer address');
        self::assertCount(3, $loaded, 'the area\'s, loaded before');
        self::assertSame(0, $this->inTransaction(static fn(): int => $records->replaceValues([], '  ', ['erased' => true])), 'nothing named, nothing changed');
    }

    public function testTheOldOnesAreTakenAway(): void
    {
        $this->saved('orders', self::USER, '/orders/1', '1990-01-01 09:59:59');
        $edge = $this->saved('orders', self::USER, '/orders/2', '1990-01-01 10:00:00');
        $records = $this->changeRecords();

        self::assertSame(1, $this->inTransaction(static fn(): int => $records->removeOlderThan(new \DateTimeImmutable('1990-01-01 12:00:00 Europe/Sofia'))), 'before the moment, in whatever zone it is given');
        $this->forget();
        self::assertSame([$edge], self::ids($records->search(self::AREA . 'orders', null, 0, 10)[0]), 'the moment itself is kept');
    }

    /** A record is saved and the log changed in one of the shop's transactions only, as the real store writes. */
    public function testAWriteNeedsATransaction(): void
    {
        $records = $this->changeRecords();
        $kept = $this->saved('orders', self::USER, '/orders/1', '1990-01-01 10:00:00');
        $refused = 0;
        foreach ([
            static fn() => $records->save(new ChangeRecord(self::USER, 'Ann', self::AREA . 'orders', 'PATCH', self::PATH . '/outside', [], new \DateTimeImmutable('1990-01-01 10:00:00 UTC'))),
            static fn() => $records->replaceValues([self::PATH . '/orders/1'], null, ['erased' => true]),
            static fn() => $records->removeOlderThan(new \DateTimeImmutable('1991-01-01 UTC')),
        ] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(3, $refused, 'every write outside a transaction is refused');
        [$page] = $this->changeRecords()->search(self::AREA . 'orders', null, 0, 10);
        self::assertSame([[$kept], ['status' => 'completed']], [self::ids($page), $page[0]->values()], 'nothing kept, changed or taken away');
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return int the record's id
     */
    private function saved(string $area, int $user, string $path, string $at, array $values = ['status' => 'completed']): int
    {
        $records = $this->changeRecords();
        $record = new ChangeRecord($user, 'Ann', self::AREA . $area, 'PATCH /orders/(?P<id>\d+)', self::PATH . $path, $values, new \DateTimeImmutable($at . ' UTC'), 'api_key', 'Robot');
        $this->inTransaction(static fn() => $records->save($record));

        return $record->id();
    }

    /**
     * @param list<ChangeRecord> $records
     *
     * @return list<int>
     */
    private static function ids(array $records): array
    {
        return array_map(static fn(ChangeRecord $record): int => $record->id(), $records);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Customers\Domain\CustomerGroup;
use OrillaCart\Customers\Domain\CustomerGroupRepository;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of customer groups does, MySQL's and the tests' alike (PLAN 1160): the groups by name as the
 * database's collation orders them, a name once whatever its letter case, the members of each and the groups of
 * each customer, and nothing for a group that is not there.
 */
abstract class CustomerGroupRepositoryContract extends TestCase
{
    use WritesNeedATransaction;

    /** Names no shop gives, so a test on a site with groups of its own sees only its own. */
    protected const string PREFIX = 'Contract group ';
    /** Customers no shop has. */
    protected const int CUSTOMER = 999_999_160;

    abstract protected function customerGroups(): CustomerGroupRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testGroupsAreListedByNameAndFoundByNameWhateverItsLetterCase(): void
    {
        foreach (['wholesale', 'Trade', 'agents'] as $name) {
            $this->saved(self::PREFIX . $name);
        }
        $this->forget();

        self::assertSame([self::PREFIX . 'agents', self::PREFIX . 'Trade', self::PREFIX . 'wholesale'], $this->own($this->customerGroups()->all()), 'by name as the collation orders it, not capitals first');
        self::assertSame(self::PREFIX . 'Trade', $this->customerGroups()->findByName(' ' . mb_strtoupper(self::PREFIX . 'trade') . ' ')?->name(), 'trimmed, whatever the letter case');
        self::assertNull($this->customerGroups()->findByName(self::PREFIX . 'Retail'));
    }

    public function testANameIsOneGroupsWhateverItsLetterCase(): void
    {
        $this->saved(self::PREFIX . 'VIP');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved(self::PREFIX . 'vip');
    }

    public function testEachCustomersGroupsAndEachGroupsMembers(): void
    {
        $gold = $this->saved(self::PREFIX . 'Gold', [self::CUSTOMER, self::CUSTOMER + 1]);
        $silver = $this->saved(self::PREFIX . 'Silver', [self::CUSTOMER]);
        $empty = $this->saved(self::PREFIX . 'Empty');
        $this->forget();
        $groups = $this->customerGroups();

        $of = $groups->groupIdsOf(self::CUSTOMER);
        sort($of);
        self::assertSame([$gold, $silver], $of);
        self::assertSame([], $groups->groupIdsOf(self::CUSTOMER + 2), 'in none');
        $many = $groups->groupIdsOfMany([self::CUSTOMER, self::CUSTOMER + 1, self::CUSTOMER + 2]);
        $many = array_map(static function (array $ids): array {
            sort($ids);

            return $ids;
        }, $many);
        ksort($many);
        self::assertSame([self::CUSTOMER => [$gold, $silver], self::CUSTOMER + 1 => [$gold]], $many, 'a customer in no group left out');
        self::assertSame([], $groups->groupIdsOfMany([]));

        $counts = $groups->memberCounts();
        self::assertSame(2, $counts[$gold] ?? null);
        self::assertSame(1, $counts[$silver] ?? null);
        self::assertArrayNotHasKey($empty, $counts, 'a group without members is left out');
    }

    public function testAGroupIsFoundWithItsMembersUntilItIsDeleted(): void
    {
        $id = $this->saved(self::PREFIX . 'Friends', [self::CUSTOMER]);
        $this->forget();
        $groups = $this->customerGroups();

        $group = self::kept($groups->find($id));
        $group->remove(self::CUSTOMER);
        $group->add(self::CUSTOMER + 1);
        $group->rename(self::PREFIX . 'Family');
        $this->inTransaction(static fn() => $groups->save($group));
        $this->forget();
        $group = self::kept($groups->find($id));
        self::assertSame([self::PREFIX . 'Family', [self::CUSTOMER + 1]], [$group->name(), $group->customerIds()]);
        self::assertSame([], $groups->groupIdsOf(self::CUSTOMER), 'the member taken out is no longer one');

        $this->inTransaction(static fn() => $groups->delete($group));
        $this->forget();
        self::assertNull($groups->find($id));
        self::assertSame([], $groups->groupIdsOf(self::CUSTOMER + 1), 'its members go with it');
        self::assertArrayNotHasKey($id, $groups->memberCounts());
    }

    public function testAGroupIsFilledWithTheseCustomersAndNoOthers(): void
    {
        $id = $this->saved(self::PREFIX . 'Kept', [self::CUSTOMER, self::CUSTOMER + 1]);
        $this->forget();
        $groups = $this->customerGroups();

        $group = self::kept($groups->find($id));
        $group->fill([self::CUSTOMER + 1, self::CUSTOMER + 2, self::CUSTOMER + 2]);
        $this->inTransaction(static fn() => $groups->save($group));
        $this->forget();
        self::assertEqualsCanonicalizing([self::CUSTOMER + 1, self::CUSTOMER + 2], self::kept($groups->find($id))->customerIds());
    }

    /** PLAN 1194: groups are changed in one of the shop's transactions only. */
    public function testAWriteNeedsATransaction(): void
    {
        $groups = $this->customerGroups();
        $id = $this->saved('Contract 1194 outside');
        $group = $groups->find($id) ?? self::fail('saved');

        self::assertRefusedOutsideATransaction([
            'save' => static fn() => $groups->save(new CustomerGroup('Contract 1194 never')),
            'delete' => static fn() => $groups->delete($group),
        ]);
        self::assertNull($groups->findByName('Contract 1194 never'));
        $this->inTransaction(static fn() => $groups->delete($group));
    }

    /**
     * @param list<int> $customers
     *
     * @return int the group's id
     */
    private function saved(string $name, array $customers = []): int
    {
        $groups = $this->customerGroups();
        $group = new CustomerGroup($name);
        foreach ($customers as $customer) {
            $group->add($customer);
        }
        $this->inTransaction(static fn() => $groups->save($group));

        return $group->id();
    }

    /**
     * @param list<CustomerGroup> $groups
     *
     * @return list<string> the names of the test's own, in the order given
     */
    private function own(array $groups): array
    {
        return array_values(array_filter(array_map(static fn(CustomerGroup $group): string => $group->name(), $groups), static fn(string $name): bool => str_starts_with($name, self::PREFIX)));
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

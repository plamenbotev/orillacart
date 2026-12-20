<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\Percentage;
use OrillaCart\Tax\Domain\TaxGroup;
use OrillaCart\Tax\Domain\TaxGroupRepository;
use OrillaCart\Tax\Domain\TaxRate;
use OrillaCart\Tax\Domain\TaxRateDetails;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of tax groups does, MySQL's and the tests' alike (PLAN 1160): the groups by name as the
 * database's collation orders them, each with its rates numbered on save and listed by priority, a rate taken out
 * gone with the next save, the rates going with their group, and every change in one of the shop's transactions.
 */
abstract class TaxGroupRepositoryContract extends TestCase
{
    /** Names no shop gives, so a test on a site with groups of its own sees only its own. */
    protected const string PREFIX = 'Contract tax ';

    abstract protected function taxGroups(): TaxGroupRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testGroupsAreListedByNameAsTheCollationOrdersThem(): void
    {
        foreach (['reduced', 'Standard', 'zero', 'Accommodation'] as $name) {
            $this->saved(new TaxGroup(self::PREFIX . $name));
        }
        $this->forget();

        self::assertSame([self::PREFIX . 'Accommodation', self::PREFIX . 'reduced', self::PREFIX . 'Standard', self::PREFIX . 'zero'], $this->own($this->taxGroups()->all()), 'by name, letter case aside, not capitals first');
    }

    public function testAGroupKeepsItsRatesNumberedAndInTheirOrder(): void
    {
        $group = new TaxGroup(self::PREFIX . 'Standard');
        $group->changeTaxCode('P0000000');
        $group->addRate(new TaxRateDetails('DE', null, Percentage::of('19'), 'VAT', 1));
        $group->addRate(new TaxRateDetails('US', 'TX', Percentage::of('6.25'), 'State tax', 0, compound: false, cities: ['AUSTIN'], shipping: false));
        $group->addRate(new TaxRateDetails('US', 'TX', Percentage::of('2'), 'City tax', 0, compound: true, code: 'TX-AUS'));
        $id = $this->saved($group);
        self::assertTrue(array_all($group->rates(), static fn(TaxRate $rate): bool => $rate->isSaved()), 'every rate has its id after the save');
        $this->forget();

        $found = self::kept($this->taxGroups()->find($id));
        self::assertSame([self::PREFIX . 'Standard', 'P0000000'], [$found->name(), $found->taxCode()]);
        self::assertSame(['State tax', 'City tax', 'VAT'], array_map(static fn(TaxRate $rate): string => $rate->details()->name, $found->rates()), 'by priority, then as they were added');
        $state = $found->rates()[0]->details();
        self::assertSame(['US', 'TX', '6.2500', ['AUSTIN'], false], [$state->country, $state->state, $state->percent->toFixed(), $state->cities, $state->shipping]);
        self::assertSame(['TX-AUS', true], [$found->rates()[1]->details()->code, $found->rates()[1]->details()->compound]);
        self::assertNull($this->taxGroups()->find($id + 1_000_000), 'no such group');
    }

    public function testARateTakenOutAndTheGroupRemovedAreGone(): void
    {
        $group = new TaxGroup(self::PREFIX . 'Reduced');
        $group->addRate(new TaxRateDetails('FR', null, Percentage::of('5.5'), 'Reduced VAT'));
        $group->addRate(new TaxRateDetails('BE', null, Percentage::of('6'), 'Reduced VAT'));
        $id = $this->saved($group);
        $this->forget();
        $groups = $this->taxGroups();

        $found = self::kept($groups->find($id));
        $found->removeRate($found->rates()[0]->id());
        $found->rename(self::PREFIX . 'Lower');
        $this->inTransaction(static fn() => $groups->save($found));
        $this->forget();
        $found = self::kept($groups->find($id));
        self::assertSame([self::PREFIX . 'Lower', ['BE']], [$found->name(), array_map(static fn(TaxRate $rate): string => $rate->details()->country, $found->rates())]);

        $this->inTransaction(static fn() => $groups->remove($found));
        $this->forget();
        self::assertNull($groups->find($id));
        self::assertSame([], $this->own($groups->all()));
    }

    /** A group is saved and removed in one of the shop's transactions only, as the real store flushes. */
    public function testAWriteNeedsATransaction(): void
    {
        $groups = $this->taxGroups();
        $kept = new TaxGroup(self::PREFIX . 'Kept');
        $this->saved($kept);
        $refused = 0;
        foreach ([static fn() => $groups->save(new TaxGroup(self::PREFIX . 'Outside')), static fn() => $groups->remove($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'a save and a remove outside a transaction are refused');
        self::assertSame([self::PREFIX . 'Kept'], $this->own($this->taxGroups()->all()), 'the refused save kept nothing, the refused remove took nothing away');
    }

    /** @return int the group's id */
    private function saved(TaxGroup $group): int
    {
        $groups = $this->taxGroups();
        $this->inTransaction(static fn() => $groups->save($group));

        return $group->id();
    }

    /**
     * @param list<TaxGroup> $groups
     *
     * @return list<string> the names of the test's own, in the order given
     */
    private function own(array $groups): array
    {
        return array_values(array_filter(array_map(static fn(TaxGroup $group): string => $group->name(), $groups), static fn(string $name): bool => str_starts_with($name, self::PREFIX)));
    }

    private static function kept(?TaxGroup $found): TaxGroup
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}

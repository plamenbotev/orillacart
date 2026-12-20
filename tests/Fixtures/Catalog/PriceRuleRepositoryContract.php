<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\PriceRule;
use OrillaCart\Catalog\Domain\PriceRuleDraft;
use OrillaCart\Catalog\Domain\PriceRuleRepository;
use OrillaCart\Catalog\Domain\PriceTier;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of price rules does, MySQL's and the tests' alike (PLAN 1160): the Price rules screen lists
 * them by name as the database's _ci collation sorts, then by when they were made; prices ask for the switched-on
 * ones, whatever their dates, read again after a save or a delete; a rule is kept whole; and it is saved and
 * deleted in a transaction only. Their names start with "Contract 1160 ", which no shop's own rule does.
 */
abstract class PriceRuleRepositoryContract extends TestCase
{
    abstract protected function rules(): PriceRuleRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAMissingRuleIsNone(): void
    {
        self::assertNull($this->rules()->find(2_000_000_000));
    }

    public function testARuleIsKeptWhole(): void
    {
        $rule = $this->saved(new PriceRuleDraft(
            'Contract 1160 whole',
            [new PriceTier(10, PriceTier::AMOUNT_OFF, Money::of('2.50')), new PriceTier(1, PriceTier::PERCENT, Money::of('5'))],
            [3],
            [11, 12],
            startsAt: new \DateTimeImmutable('2030-01-01 10:00:00', new \DateTimeZone('UTC')),
            withSales: true,
            combines: true,
        ));
        $this->forget();

        $found = $this->rules()->find($rule->id()) ?? self::fail('saved, and found');
        self::assertSame(['Contract 1160 whole', [3], [11, 12], '2030-01-01 10:00:00', true, true], [$found->name(), $found->groupIds(), $found->productIds(), $found->startsAt()?->format('Y-m-d H:i:s'), $found->goesWithSales(), $found->combines()]);
        self::assertSame([1, 10], array_map(static fn(PriceTier $tier): int => $tier->minQuantity, $found->tiers()), 'its tiers, from the fewest items');
    }

    public function testTheListIsByNameAsTheDatabaseSortsThem(): void
    {
        $zebra = $this->saved(self::draft('Contract 1160 Zebra'));
        $apple = $this->saved(self::draft('Contract 1160 Apple'));
        $twin = $this->saved(self::draft('Contract 1160 apple'));
        $this->forget();

        self::assertSame([$apple->id(), $twin->id(), $zebra->id()], $this->ours($this->rules()->all()), 'letter case aside, then the first made first');
    }

    public function testTheActiveOnesAreThoseSwitchedOnReadAgainAfterAChange(): void
    {
        $rules = $this->rules();
        $on = $this->saved(self::draft('Contract 1160 on'));
        $later = $this->saved(new PriceRuleDraft('Contract 1160 later', [self::tier()], startsAt: new \DateTimeImmutable('2099-01-01', new \DateTimeZone('UTC'))));
        $off = $this->saved(new PriceRuleDraft('Contract 1160 off', [self::tier()], active: false));

        self::assertSame([$on->id(), $later->id()], $this->ours($rules->active()), 'switched on, whatever their dates, the first made first');
        $deleted = $on->id();
        $this->inTransaction(static fn() => $rules->delete($on));
        $off->change(new PriceRuleDraft('Contract 1160 off', [self::tier()], active: true));
        $this->inTransaction(static fn() => $rules->save($off));
        self::assertSame([$later->id(), $off->id()], $this->ours($rules->active()), 'a save and a delete are seen by the next read');
        self::assertNull($rules->find($deleted), 'deleted');
    }

    public function testAWriteNeedsATransaction(): void
    {
        $rules = $this->rules();
        $kept = $this->saved(self::draft('Contract 1160 kept'));
        $refused = 0;
        foreach ([static fn() => $rules->save(new PriceRule(self::draft('Contract 1160 outside'))), static fn() => $rules->delete($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused, 'a save and a delete outside a transaction are refused');
    }

    private static function draft(string $name): PriceRuleDraft
    {
        return new PriceRuleDraft($name, [self::tier()]);
    }

    private static function tier(): PriceTier
    {
        return new PriceTier(1, PriceTier::PERCENT, Money::of('10'));
    }

    private function saved(PriceRuleDraft $draft): PriceRule
    {
        $rules = $this->rules();
        $rule = new PriceRule($draft);
        $this->inTransaction(static fn() => $rules->save($rule));

        return $rule;
    }

    /**
     * @param list<PriceRule> $rules
     *
     * @return list<int> the ids of this contract's rules among them, in their order
     */
    private function ours(array $rules): array
    {
        return array_values(array_map(static fn(PriceRule $rule): int => $rule->id(), array_filter($rules, static fn(PriceRule $rule): bool => str_starts_with($rule->name(), 'Contract 1160 '))));
    }
}

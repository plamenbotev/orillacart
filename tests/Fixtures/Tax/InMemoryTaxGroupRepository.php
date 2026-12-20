<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\TaxGroup;
use OrillaCart\Tax\Domain\TaxGroupRepository;
use OrillaCart\Tax\Domain\TaxRate;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * Keeps groups in memory and numbers groups and rates on save, as the database does.
 */
final class InMemoryTaxGroupRepository implements TaxGroupRepository
{
    use WrittenInTransactions;

    /** @var array<int, TaxGroup> */
    private array $groups = [];
    private int $nextGroupId = 1;
    private int $nextRateId = 1;

    public function all(): array
    {
        $groups = array_values($this->groups);
        // By name as MySQL's _ci collation orders it, letter case aside (PLAN 1160), then by id.
        usort($groups, static fn(TaxGroup $a, TaxGroup $b): int => [MappedKeys::order($a->name(), $b->name()), $a->id()] <=> [0, $b->id()]);

        return $groups;
    }

    public function find(int $id): ?TaxGroup
    {
        return $this->groups[$id] ?? null;
    }

    public function save(TaxGroup $group): void
    {
        MappedKeys::refuseTooLong($group);
        $this->written('A tax group');
        $id = new \ReflectionProperty(TaxGroup::class, 'id');
        if ($id->getValue($group) === null) {
            $id->setValue($group, $this->nextGroupId++);
        }
        $rateId = new \ReflectionProperty(TaxRate::class, 'id');
        foreach ($group->rates() as $rate) {
            if (!$rate->isSaved()) {
                $rateId->setValue($rate, $this->nextRateId++);
            }
        }
        $this->groups[$group->id()] = $group;
    }

    public function remove(TaxGroup $group): void
    {
        $this->written('A tax group');
        unset($this->groups[$group->id()]);
    }
}

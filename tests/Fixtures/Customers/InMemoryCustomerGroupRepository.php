<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Domain\CustomerGroup;
use OrillaCart\Customers\Domain\CustomerGroupRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryCustomerGroupRepository implements CustomerGroupRepository
{
    use WrittenInTransactions;

    /** @var array<int, CustomerGroup> */
    public array $groups = [];
    private int $nextId = 1;

    public function all(): array
    {
        $groups = array_values($this->groups);
        // By name as MySQL's collation orders it (PLAN 1160).
        usort($groups, static fn(CustomerGroup $a, CustomerGroup $b): int => MappedKeys::order($a->name(), $b->name()));

        return $groups;
    }

    public function find(int $id): ?CustomerGroup
    {
        return $this->groups[$id] ?? null;
    }

    public function findByName(string $name): ?CustomerGroup
    {
        foreach ($this->groups as $group) {
            if (MappedKeys::same($group->name(), trim($name))) {
                return $group;
            }
        }

        return null;
    }

    public function groupIdsOfMany(array $customerIds): array
    {
        $groups = [];
        foreach ($customerIds as $customerId) {
            $ids = $this->groupIdsOf($customerId);
            if ($ids !== []) {
                $groups[$customerId] = $ids;
            }
        }

        return $groups;
    }

    public function memberCounts(): array
    {
        $counts = [];
        foreach ($this->groups as $group) {
            // Counted from the members, as the database counts them: a group without any is left out (PLAN 1160).
            if ($group->customerIds() !== []) {
                $counts[$group->id()] = \count($group->customerIds());
            }
        }

        return $counts;
    }

    public function groupIdsOf(int $customerId): array
    {
        return array_values(array_map(static fn(CustomerGroup $group): int => $group->id(), array_filter($this->groups, static fn(CustomerGroup $group): bool => $group->contains($customerId))));
    }

    public function save(CustomerGroup $group): void
    {
        $this->written('A customer group');
        MappedKeys::refuseDuplicate($group, $this->groups);
        $id = new \ReflectionProperty(CustomerGroup::class, 'id');
        if ($id->getValue($group) === null) {
            $id->setValue($group, $this->nextId++);
        }
        $this->groups[$group->id()] = $group;
    }

    public function delete(CustomerGroup $group): void
    {
        $this->written('A customer group');
        unset($this->groups[$group->id()]);
    }
}

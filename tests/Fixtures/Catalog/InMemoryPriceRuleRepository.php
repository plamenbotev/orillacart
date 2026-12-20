<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\PriceRule;
use OrillaCart\Catalog\Domain\PriceRuleRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryPriceRuleRepository implements PriceRuleRepository
{
    /** @var array<int, PriceRule> */
    public array $rules = [];
    private int $nextId = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function all(): array
    {
        $rules = array_values($this->rules);
        // By name as the column's _ci collation sorts, then the first made first (PLAN 1160).
        usort($rules, static fn(PriceRule $a, PriceRule $b): int => [MappedKeys::order($a->name(), $b->name()), $a->id()] <=> [0, $b->id()]);

        return $rules;
    }

    public function active(): array
    {
        return array_values(array_filter($this->rules, static fn(PriceRule $rule): bool => $rule->isActive()));
    }

    public function find(int $id): ?PriceRule
    {
        return $this->rules[$id] ?? null;
    }

    public function save(PriceRule $rule): void
    {
        $this->transactions?->written('A price rule');
        MappedKeys::refuseTooLong($rule);
        $id = new \ReflectionProperty(PriceRule::class, 'id');
        if ($id->getValue($rule) === null) {
            $id->setValue($rule, $this->nextId++);
        }
        $this->rules[$rule->id()] = $rule;
    }

    public function delete(PriceRule $rule): void
    {
        $this->transactions?->written('A price rule');
        unset($this->rules[$rule->id()]);
    }
}

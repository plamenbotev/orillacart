<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\PriceRuleRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryPriceRuleRepository;
use OrillaCart\Tests\Fixtures\Catalog\PriceRuleRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' price rules, to the same contract as MySQL's (DoctrinePriceRuleRepositoryTest). */
final class InMemoryPriceRuleRepositoryTest extends PriceRuleRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryPriceRuleRepository $rules;

    protected function setUp(): void
    {
        $this->rules = new InMemoryPriceRuleRepository($this->transactions = new ImmediateTransactions());
    }

    protected function rules(): PriceRuleRepository
    {
        return $this->rules;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}

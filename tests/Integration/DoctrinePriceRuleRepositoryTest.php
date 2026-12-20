<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Domain\PriceRuleRepository;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrinePriceRuleRepository;
use OrillaCart\Tests\Fixtures\Catalog\PriceRuleRepositoryContract;

/** The price rules in MySQL, to the same contract as the tests' (InMemoryPriceRuleRepositoryTest). */
final class DoctrinePriceRuleRepositoryTest extends PriceRuleRepositoryContract
{
    use ContractInMySql;

    private ?DoctrinePriceRuleRepository $rules = null;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    /** One for the test, as the shop's container keeps one: the active rules it read are kept for the request. */
    protected function rules(): PriceRuleRepository
    {
        return $this->rules ??= new DoctrinePriceRuleRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('price_rules', 'name LIKE %s', 'Contract 1160 %');
    }
}

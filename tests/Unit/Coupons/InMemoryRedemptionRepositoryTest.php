<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Coupons;

use OrillaCart\Coupons\Domain\RedemptionRepository;
use OrillaCart\Tests\Fixtures\Coupons\InMemoryRedemptionRepository;
use OrillaCart\Tests\Fixtures\Coupons\RedemptionRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' coupon uses, to the same contract as MySQL's (DoctrineRedemptionRepositoryTest). */
final class InMemoryRedemptionRepositoryTest extends RedemptionRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryRedemptionRepository $redemptions;

    protected function setUp(): void
    {
        $this->redemptions = new InMemoryRedemptionRepository($this->transactions = new ImmediateTransactions());
    }

    protected function redemptions(): RedemptionRepository
    {
        return $this->redemptions;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}

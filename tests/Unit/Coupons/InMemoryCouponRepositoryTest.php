<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Coupons;

use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Tests\Fixtures\Coupons\CouponRepositoryContract;
use OrillaCart\Tests\Fixtures\Coupons\InMemoryCouponRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' coupons, to the same contract as MySQL's (DoctrineCouponRepositoryTest). */
final class InMemoryCouponRepositoryTest extends CouponRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryCouponRepository $coupons;

    protected function setUp(): void
    {
        $this->coupons = new InMemoryCouponRepository($this->transactions = new ImmediateTransactions());
    }

    protected function coupons(): CouponRepository
    {
        return $this->coupons;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}

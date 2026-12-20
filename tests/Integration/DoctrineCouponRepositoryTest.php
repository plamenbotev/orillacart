<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Coupons\Infrastructure\Doctrine\DoctrineCouponRepository;
use OrillaCart\Tests\Fixtures\Coupons\CouponRepositoryContract;

/** The coupons in MySQL, to the same contract as the tests' (InMemoryCouponRepositoryTest). */
final class DoctrineCouponRepositoryTest extends CouponRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function coupons(): CouponRepository
    {
        return new DoctrineCouponRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('coupons', 'code LIKE %s', 'ZZCT%');
        wp_cache_flush();
    }
}

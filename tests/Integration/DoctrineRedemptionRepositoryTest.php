<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Coupons\Domain\RedemptionRepository;
use OrillaCart\Coupons\Infrastructure\Doctrine\DoctrineRedemptionRepository;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Tests\Fixtures\Coupons\RedemptionRepositoryContract;

/** The coupons' uses in MySQL, to the same contract as the tests' (InMemoryRedemptionRepositoryTest). */
final class DoctrineRedemptionRepositoryTest extends RedemptionRepositoryContract
{
    use RereadEntities;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function redemptions(): RedemptionRepository
    {
        return new DoctrineRedemptionRepository($this->entities(), new DoctrineLoadedEntities($this->entities()));
    }

    private function clean(): void
    {
        $this->deleteOwn('coupon_redemptions', 'coupon_id >= 2000000000');
        $turns = array_map(static fn(string $who): string => "'" . hash('sha256', $who) . "'", ['customer:' . self::CUSTOMER, 'email:zzct.ada@example.com', 'email:zzct.bob@example.com']);
        $this->deleteOwn('coupon_first_order_turns', 'who IN (' . implode(', ', $turns) . ')');
    }
}

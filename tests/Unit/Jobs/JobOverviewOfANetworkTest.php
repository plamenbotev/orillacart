<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Jobs\Application\JobOverview;
use OrillaCart\Jobs\Application\JobSites;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;

/**
 * On a network, which other sites run the shop is told on the jobs screen only to whoever runs the network: the
 * staff of one site are not told, and the sites are not walked for them.
 */
final class JobOverviewOfANetworkTest extends TestCase
{
    public function testTheNetworksOtherShopsAreToldToItsOperator(): void
    {
        $sites = self::sites(network: true, operator: true);

        self::assertSame([3 => JobSites::PLUGINS, 5 => JobSites::THEME], $this->overview($sites)->overview()->leavesOut);
    }

    public function testOneSitesStaffAreNotToldAndTheSitesAreNotLookedFor(): void
    {
        $sites = self::sites(network: true, operator: false);

        self::assertSame([], $this->overview($sites)->overview()->leavesOut);
        self::assertSame(0, $sites->looked);
    }

    public function testAShopOnOneSiteHasNoOthers(): void
    {
        $sites = self::sites(network: false, operator: true);

        self::assertSame([], $this->overview($sites)->overview()->leavesOut);
        self::assertSame(0, $sites->looked);
    }

    private function overview(JobSites $sites): JobOverview
    {
        $jobs = new TestJobs();

        return new JobOverview($jobs->queue, $jobs->queue->failed, $jobs, $jobs->workers, $jobs->jobs, $jobs->clock, $sites);
    }

    /** @return JobSites&object{looked: int} */
    private static function sites(bool $network, bool $operator): JobSites
    {
        return new class ($network, $operator) implements JobSites {
            /** How often the network's sites were walked. */
            public int $looked = 0;

            public function __construct(private readonly bool $network, private readonly bool $operator) {}

            public function network(): bool
            {
                return $this->network;
            }

            public function askedByItsOperator(): bool
            {
                return $this->network && $this->operator;
            }

            public function sites(): array
            {
                return [1];
            }

            public function apart(): array
            {
                ++$this->looked;

                return [3 => JobSites::PLUGINS, 5 => JobSites::THEME];
            }

            public function outdated(): bool
            {
                return false;
            }

            public function chores(): void {}

            public function on(int $site, \Closure $work): mixed
            {
                throw new \LogicException('The overview runs no job.');
            }
        };
    }
}

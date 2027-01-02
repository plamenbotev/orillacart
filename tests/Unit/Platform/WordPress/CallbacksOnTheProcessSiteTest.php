<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Platform\KernelSite;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Scheduling\ScheduledTaskRegistrar;
use OrillaCart\Platform\WordPress\SiteKernels;
use OrillaCart\Shared\WordPress\ScheduledTask;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * What WordPress calls back for the shop (a scheduled task here; a block's render and a route go the same way) was
 * registered once, by the container the plugin booted with. Called while the process is on another site of a
 * network, it runs on that site's shop or not at all, never on the booting site's with the other's data
 * (SiteKernels::onProcessSite()). wp-env is not a network, so the sites are containers here.
 */
final class CallbacksOnTheProcessSiteTest extends TestCase
{
    private int $now = 1;
    /** @var array<int, ContainerInterface|string> */
    private array $containers = [];
    private PluginContext $context;

    protected function setUp(): void
    {
        $this->context = new PluginContext(\dirname(__DIR__, 4) . '/orillacart.php', '1.0.0');
        SiteKernels::pretend(fn(): int => $this->now, fn(int $site): ContainerInterface|string|null => $this->containers[$site] ?? null);
    }

    protected function tearDown(): void
    {
        SiteKernels::pretend(null, null);
    }

    public function testOnItsOwnSiteTheBootingShopRuns(): void
    {
        [$booted, $task] = $this->registrar(1);

        $this->fire($booted);

        self::assertSame(1, $task->runs);
    }

    public function testSwitchedToAnotherSiteThatSitesShopRunsAndTheBootingOneDoesNot(): void
    {
        [$booted, $taskA] = $this->registrar(1);
        [$other, $taskB] = $this->registrar(2);
        $this->containers[2] = self::locator([ScheduledTaskRegistrar::class => $other]);

        $this->now = 2;
        $this->fire($booted);

        self::assertSame([0, 1], [$taskA->runs, $taskB->runs]);
    }

    public function testSwitchedToASiteWithoutTheShopOrBehindItsUpgradeNothingRuns(): void
    {
        [$booted, $task] = $this->registrar(1);
        $this->containers[4] = SiteKernels::BEHIND;

        $this->now = 3;
        self::assertSame(SiteKernels::OFF, $this->fire($booted));
        $this->now = 4;
        self::assertSame(SiteKernels::BEHIND, $this->fire($booted));

        self::assertSame(0, $task->runs);
    }

    public function testInsideAStepTheStepsOwnShopRuns(): void
    {
        [$booted, $taskA] = $this->registrar(1);
        [$other, $taskB] = $this->registrar(2);
        $step = self::locator([ScheduledTaskRegistrar::class => $other]);

        $this->now = 2;
        SiteKernels::within($step, fn(): mixed => $this->fire($booted));

        self::assertSame([0, 1], [$taskA->runs, $taskB->runs], 'no second container is made for the site of the step');
    }

    public function testAContainerThatIsNotTheSitesIsRefused(): void
    {
        [$booted, $taskA] = $this->registrar(1);
        [$wrong, $taskB] = $this->registrar(5);
        $this->containers[2] = self::locator([ScheduledTaskRegistrar::class => $wrong]);
        $this->now = 2;

        try {
            $this->fire($booted);
            self::fail('A container of site 5 ran what fired on site 2.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('site 2', $e->getMessage());
        }
        self::assertSame([0, 0], [$taskA->runs, $taskB->runs]);
    }

    /** As the action the registrar adds does; answers why it was passed over, "ran" otherwise. */
    private function fire(ScheduledTaskRegistrar $registered): ?string
    {
        return SiteKernels::onProcessSite($registered, $this->context, static function (ScheduledTaskRegistrar $there): string {
            $there->run(RanTask::hook());

            return 'ran';
        }, static fn(?string $why): ?string => $why);
    }

    /** @return array{ScheduledTaskRegistrar, RanTask} */
    private function registrar(int $site): array
    {
        $task = new RanTask();

        /** @var ServiceLocator<ScheduledTask> $tasks */
        $tasks = new ServiceLocator([RanTask::hook() => static fn(): RanTask => $task]);

        return [new ScheduledTaskRegistrar($tasks, new KernelSite($site), $this->context), $task];
    }

    /** @param array<string, object> $services */
    private static function locator(array $services): ContainerInterface
    {
        return new ServiceLocator(array_map(static fn(object $service): \Closure => static fn(): object => $service, $services));
    }
}

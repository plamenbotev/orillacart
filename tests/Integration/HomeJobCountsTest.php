<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\LowStock;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobHandlers;
use OrillaCart\Jobs\Application\JobOverview;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Jobs\Application\JobWorkers;
use OrillaCart\Jobs\Infrastructure\WordPress\Admin\JobsHealth;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Reports\Application\Home;
use OrillaCart\Reports\Application\Reports;
use OrillaCart\Settings\Application\SetupState;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Settings\Application\StatusReport;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Tests\Fixtures\Jobs\CountingJobQueue;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;

/**
 * Home and its status checks count the jobs that wait, which a large reindex makes slow, not at all: they need
 * only whether anything runs the jobs and how many failed (PLAN 1180). The jobs screen still counts them.
 */
final class HomeJobCountsTest extends RestTestCase
{
    public function testHomeDoesNotCountTheJobsThatWait(): void
    {
        $this->actAs('administrator');
        $container = self::kernel()->container();
        // The services as the container makes them; the queue they read, counted.
        $shown = self::service($container, JobOverview::class);
        $real = self::service($container, Home::class);
        $queue = new CountingJobQueue(self::held($shown, 'queue', JobQueue::class));
        $jobs = new JobOverview(
            $queue,
            self::held($shown, 'failed', FailedJobs::class),
            self::held($shown, 'handlers', JobHandlers::class),
            self::service($container, JobWorkers::class),
            self::service($container, Jobs::class),
            new NativeClock(),
        );
        $health = new JobsHealth($jobs);
        // The shop's report with the jobs check alone: the checks, and what the shop runs on with the check's facts.
        $status = new class ($health) implements StatusReport {
            public function __construct(private readonly JobsHealth $health) {}

            public function report(): array
            {
                return ['checks' => $this->checks(), 'sections' => [['title' => 'The shop', 'fields' => array_values($this->health->info())]]];
            }

            public function checks(): array
            {
                $found = $this->health->check();

                return [['id' => 'jobs', 'check' => 'jobs', 'status' => $found->status, 'finding' => $found->label, 'description' => $found->description, 'action_url' => $found->actionUrl, 'action_label' => $found->actionLabel]];
            }
        };
        $home = new Home(
            self::service($container, Reports::class),
            self::held($real, 'calendar', ShopCalendar::class),
            self::service($container, OrderService::class),
            self::service($container, LowStock::class),
            $jobs,
            $status,
            self::held($real, 'setup', SetupState::class),
            self::held($real, 'extensions', InstalledExtensions::class),
            new NullLogger(),
            new NativeClock(),
        );

        $home->overview();

        self::assertSame([], array_intersect_key($queue->reads, array_flip(['waitingByQueue', 'waitingByType', 'scheduled', 'history'])), 'Home asked the queue what waits');

        $jobs->overview();
        self::assertSame(1, $queue->reads['waitingByQueue'] ?? 0, 'the jobs screen still counts what waits, once');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(\Psr\Container\ContainerInterface $container, string $id): object
    {
        $service = $container->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /**
     * What a service the container made holds: the ones it made for it alone are not to be had otherwise.
     *
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    private static function held(object $service, string $property, string $type): object
    {
        $held = new \ReflectionProperty($service, $property)->getValue($service);
        self::assertInstanceOf($type, $held);

        return $held;
    }
}

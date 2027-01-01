<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalJobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\JobTables;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;

/**
 * The queue in MySQL where it is more than the contract every queue keeps (DbalJobQueueTest): its index, its
 * hourly counts, and the shop's screen of lanes and failed jobs.
 */
final class JobQueueTest extends RestTestCase
{
    private DbalJobQueue $queue;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $entityManager = new EntityManagerFactory(DatabaseConfig::fromWordPress(), SiteContext::now())->create();
        $tables = new JobTables($entityManager);
        $this->queue = new DbalJobQueue($tables, new DoctrineTransactions($entityManager, new AfterCommit()));
        $this->now = new \DateTimeImmutable('2030-01-01 12:00:00');
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    /** What waits of one type is read by its index alone; what it counts is in the contract (JobQueueContract). */
    public function testWhatWaitsOfOneTypeIsCountedByItsIndexAlone(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $plan = $wpdb->get_row($wpdb->prepare('EXPLAIN SELECT SUM(available_at <= %s), SUM(locked_until > %s) FROM %i WHERE type = %s', '2030-01-01 12:00:00', '2030-01-01 12:00:00', $wpdb->prefix . 'orillacart_jobs', 'test.job'), ARRAY_A);
        self::assertIsArray($plan);
        self::assertSame('job_type_waiting', $plan['key'] ?? null, 'the type\'s rows by the index');
        self::assertIsString($plan['Extra'] ?? null);
        self::assertStringContainsString('Using index', $plan['Extra'], 'and the index alone');
    }

    public function testCountsAddUpPerHourAndType(): void
    {
        $hour = $this->now->setTime(12, 0);
        $this->queue->record(['test.job' => ['done' => 3, 'retried' => 1, 'failed' => 0, 'ms' => 40]], $hour);
        $this->queue->record(['test.job' => ['done' => 2, 'retried' => 0, 'failed' => 1, 'ms' => 10]], $hour);

        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $row = $wpdb->get_row("SELECT done, retried, failed, runtime_ms FROM {$wpdb->prefix}orillacart_job_stats WHERE type = 'test.job'", ARRAY_A);
        self::assertSame(['done' => '5', 'retried' => '1', 'failed' => '1', 'runtime_ms' => '50'], $row);
    }

    public function testTheShopSeesTheLanesAndRetriesOrDeletesFailedJobs(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_failed_jobs");
        $now = new \DateTimeImmutable();
        // In a lane no handler serves, so WP-Cron's runner, which may be at work in the site meanwhile, leaves them.
        foreach (['41', '42'] as $order) {
            $this->queue->push([new NewJob('test', 'mail.order', ['order' => (int) $order, 'kind' => 'order_received'], "{$order}:order_received", $now)], $now);
            $job = $this->queue->claim(['test'], 'one', $now, static fn(string $type): StartedJob => new StartedJob($type, 300))[0];
            $this->queue->fail($job, 'The mail system refused it.', $now->modify($order === '41' ? '-1 minute' : 'now'));
        }
        $this->actAs('administrator');

        $overview = $this->data($this->request('GET', '/jobs'));
        self::assertSame(['addons', 'imports', 'invoices', 'mail', 'payments', 'privacy', 'reports', 'search', 'shipping', 'tax', 'translations', 'webhooks'], array_column(self::list($overview['lanes']), 'queue'));
        self::assertSame(2, $overview['failed']);
        self::assertContains($overview['runner'], ['workers', 'cron', 'none']);

        $failed = $this->data($this->request('GET', '/jobs/failed?type=mail.order&per_page=1'));
        self::assertSame([2, 2], [$failed['total'], $failed['pages']]);
        $job = self::list($failed['jobs'])[0];
        self::assertIsArray($job);
        self::assertSame(['Order #42: order received email', 'The mail system refused it.', ['order' => 42, 'kind' => 'order_received']], [$job['about'], $job['error'], $job['payload']]);

        self::assertSame(422, $this->request('POST', '/jobs/failed/retry', ['ids' => ['x']], nonce: true)->get_status());
        self::assertSame(['retried' => 1], $this->data($this->request('POST', '/jobs/failed/retry', ['ids' => [$job['id']]], nonce: true)));
        self::assertSame(1, $this->queue->pending('mail.order'));
        self::assertSame(['deleted' => 1], $this->data($this->request('POST', '/jobs/failed/delete', ['all' => true], nonce: true)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_jobs WHERE type = 'mail.order'");
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        self::assertIsList($value);

        return $value;
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        foreach (['jobs', 'failed_jobs', 'job_stats'] as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table} WHERE type = 'test.job'");
        }
    }
}

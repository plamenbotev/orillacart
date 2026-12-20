<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalFailedJobs;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalJobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\JobTables;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tests\Fixtures\Jobs\JobQueueContract;

/** The queue in MySQL, to the same contract as the tests' (MemoryJobQueueTest). */
final class DbalJobQueueTest extends JobQueueContract
{
    private JobTables $tables;
    private Transactions $transactions;

    protected function setUp(): void
    {
        parent::setUp();
        $entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
        $this->tables = new JobTables($entities);
        $this->transactions = new DoctrineTransactions($entities, new AfterCommit());
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    protected function queue(): JobQueue
    {
        return new DbalJobQueue($this->tables, $this->transactions);
    }

    protected function failed(): FailedJobs
    {
        return new DbalFailedJobs($this->tables, $this->transactions);
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        foreach (['jobs', 'failed_jobs'] as $table) {
            $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE type IN (%s, %s)', $wpdb->prefix . 'orillacart_' . $table, 'test.job', 'test.none'));
        }
    }
}

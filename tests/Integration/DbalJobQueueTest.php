<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalFailedJobs;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalJobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\JobTables;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Tests\Fixtures\Jobs\JobQueueContract;

/** The queue in MySQL, to the same contract as the tests' (MemoryJobQueueTest). */
final class DbalJobQueueTest extends JobQueueContract
{
    private JobTables $tables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tables = new JobTables(new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create());
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    protected function queue(): JobQueue
    {
        return new DbalJobQueue($this->tables);
    }

    protected function failed(): FailedJobs
    {
        return new DbalFailedJobs($this->tables);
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

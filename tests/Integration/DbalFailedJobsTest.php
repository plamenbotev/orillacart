<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalFailedJobs;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalJobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\JobTables;
use OrillaCart\Tests\Fixtures\Jobs\FailedJobsContract;

/** The failed jobs in MySQL, to the same contract as the tests' (MemoryFailedJobsTest). */
final class DbalFailedJobsTest extends FailedJobsContract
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

    protected function failedJobs(): FailedJobs
    {
        return new DbalFailedJobs(new JobTables($this->entities()), $this->transactions());
    }

    protected function queue(): JobQueue
    {
        return new DbalJobQueue(new JobTables($this->entities()), $this->transactions());
    }

    private function clean(): void
    {
        foreach (['jobs', 'failed_jobs'] as $table) {
            $this->deleteOwn($table, 'type IN (%s, %s)', self::TYPE, self::OTHER);
        }
    }
}

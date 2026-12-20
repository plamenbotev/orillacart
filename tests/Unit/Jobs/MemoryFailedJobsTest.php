<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Tests\Fixtures\Jobs\FailedJobsContract;
use OrillaCart\Tests\Fixtures\Jobs\MemoryJobQueue;

/** The tests' failed jobs, to the same contract as MySQL's (DbalFailedJobsTest). */
final class MemoryFailedJobsTest extends FailedJobsContract
{
    private MemoryJobQueue $queue;

    protected function setUp(): void
    {
        $this->queue = new MemoryJobQueue();
    }

    protected function failedJobs(): FailedJobs
    {
        return $this->queue->failed;
    }

    protected function queue(): JobQueue
    {
        return $this->queue;
    }
}

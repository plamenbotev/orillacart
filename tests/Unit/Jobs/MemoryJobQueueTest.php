<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Tests\Fixtures\Jobs\JobQueueContract;
use OrillaCart\Tests\Fixtures\Jobs\MemoryJobQueue;

/** The tests' queue, to the same contract as MySQL's (DbalJobQueueTest). */
final class MemoryJobQueueTest extends JobQueueContract
{
    private MemoryJobQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queue = new MemoryJobQueue();
    }

    protected function queue(): JobQueue
    {
        return $this->queue;
    }

    protected function failed(): FailedJobs
    {
        return $this->queue->failed;
    }
}

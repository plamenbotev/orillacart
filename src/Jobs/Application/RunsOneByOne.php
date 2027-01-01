<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;

/** A handler that does its jobs one by one and reports each as it is finished: it says only what becomes of one. */
trait RunsOneByOne
{
    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($progress->oneByOne($jobs) as $job) {
            $progress->done($job, $this->one($job));
        }

        return [];
    }

    /** Does the job; null when it is done. */
    abstract private function one(QueuedJob $job): ?JobOutcome;
}

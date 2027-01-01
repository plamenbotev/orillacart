<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;

/** What a handler says became of jobs given to it one after another, as the runner gives them. */
final class Handled
{
    /** @return array<string, JobOutcome> by job id */
    public static function by(JobHandler $handler, QueuedJob ...$jobs): array
    {
        $outcomes = [];
        foreach ($jobs as $job) {
            $outcomes[$job->id] = $handler->handle($job) ?? JobOutcome::done();
        }

        return $outcomes;
    }
}

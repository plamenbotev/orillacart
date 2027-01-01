<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;

/**
 * A handler whose jobs are read and written many at once, as the search index takes its products: they start together
 * and end together. Only jobs never tried before run so. After a batch that failed, or whose worker died, each of its
 * jobs runs alone (handle()), so a bad one uses up no attempts but its own: its maxAttempts() is two or more.
 */
interface BatchHandler extends JobHandler
{
    /** How many jobs it takes at once, at most. */
    public function batchSize(): int;

    /**
     * @param non-empty-list<QueuedJob> $jobs
     *
     * @return array<string, JobOutcome> by job id; a job left out is done
     */
    public function handleMany(array $jobs): array;
}

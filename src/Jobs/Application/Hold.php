<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\QueuedJob;

/**
 * The jobs a worker holds while a batch runs, and until when. Before each job of a batch the jobs still to run are
 * held for a full lock again (renew), so the next job has all of its handler's lock however long the earlier ones
 * took: one write per job. The jobs of the types waiting their turn are extended only once what is left of their hold
 * is less than the next job may take (extend), and then well past it, so quick jobs do not each write it. A job
 * another worker took over all the same, as one before it ran longer than its lock, is lost, and not run here (PLAN 1554).
 */
final class Hold
{
    /** @var array<string, QueuedJob> by id */
    private array $jobs = [];
    /** @var array<string, true> by id: the jobs that are another worker's now, or gone */
    private array $lost = [];

    /**
     * @param list<QueuedJob>    $jobs    held until $until
     * @param \DateTimeImmutable $until   when the hold they have now ends
     * @param int                $seconds how long each extension holds them
     */
    public function __construct(
        private readonly JobQueue $queue,
        array $jobs,
        private \DateTimeImmutable $until,
        private readonly int $seconds,
    ) {
        foreach ($jobs as $job) {
            $this->jobs[$job->id] = $job;
        }
    }

    /**
     * The jobs are settled, or about to run under a hold of their own: no longer this one's.
     *
     * @param list<QueuedJob> $jobs
     */
    public function release(array $jobs): void
    {
        foreach ($jobs as $job) {
            unset($this->jobs[$job->id]);
        }
    }

    /** Whether the worker no longer has the job, as the last hold found. */
    public function lost(QueuedJob $job): bool
    {
        return isset($this->lost[$job->id]);
    }

    /** Holds the jobs left past a job that starts now and may take $needed seconds, when they are not held that long. */
    public function extend(\DateTimeImmutable $now, int $needed): void
    {
        if ($this->left($now) < $needed) {
            $this->holdFrom($now, $needed + $this->seconds);
        }
    }

    /** Holds the jobs left for the full $seconds from now, unless they are held that long already: a job starts. */
    public function renew(\DateTimeImmutable $now): void
    {
        if ($this->left($now) < $this->seconds) {
            $this->holdFrom($now, $this->seconds);
        }
    }

    private function left(\DateTimeImmutable $now): int
    {
        return $this->until->getTimestamp() - $now->getTimestamp();
    }

    private function holdFrom(\DateTimeImmutable $now, int $seconds): void
    {
        if ($this->jobs === []) {
            return;
        }
        $this->until = $now->modify(\sprintf('+%d seconds', $seconds));
        $kept = [];
        foreach ($this->queue->hold(array_values($this->jobs), $this->until) as $job) {
            $kept[$job->id] = $job;
        }
        $this->lost += array_fill_keys(array_map(strval(...), array_keys(array_diff_key($this->jobs, $kept))), true);
        $this->jobs = $kept;
    }
}

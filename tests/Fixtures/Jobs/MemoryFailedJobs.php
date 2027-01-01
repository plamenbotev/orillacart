<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\FailedJobs;

/**
 * Failed jobs in memory, as DbalFailedJobs keeps them; a retry pushes them back to the queue.
 */
final class MemoryFailedJobs implements FailedJobs
{
    /** @var array<int, FailedJobView> */
    public array $jobs = [];
    private int $nextId = 1;

    public function __construct(private readonly MemoryJobQueue $queue) {}

    /** One failure of each work: the later takes the place of the one before. */
    public function add(FailedJobView $job): void
    {
        $id = $job->uniqueKey === null ? null : array_find_key($this->jobs, static fn(FailedJobView $one): bool => $one->type === $job->type && $one->uniqueKey === $job->uniqueKey);
        $id ??= $this->nextId++;
        $this->jobs[$id] = new FailedJobView((string) $id, $job->queue, $job->type, $job->uniqueKey, $job->payload, $job->error, $job->attempts, $job->failedAt);
    }

    /** The work was done after all. */
    public function done(string $type, ?string $key): void
    {
        $this->jobs = array_filter($this->jobs, static fn(FailedJobView $job): bool => $key === null || $job->type !== $type || $job->uniqueKey !== $key);
    }

    public function list(?string $type, int $limit, int $offset = 0): array
    {
        $failed = array_values(array_filter($this->jobs, static fn(FailedJobView $job): bool => $type === null || $job->type === $type));
        // As MySQL lists them: by when they failed, the later failed first among those of one moment.
        usort($failed, static fn(FailedJobView $one, FailedJobView $other): int => [new \DateTimeImmutable($other->failedAt), (int) $other->id] <=> [new \DateTimeImmutable($one->failedAt), (int) $one->id]);

        return \array_slice($failed, $offset, $limit);
    }

    public function count(?string $type = null): int
    {
        return \count($this->list($type, PHP_INT_MAX));
    }

    public function retry(?array $ids, \DateTimeImmutable $now): int
    {
        foreach ($this->jobs as $job) {
            if ($ids === null || \in_array($job->id, $ids, true)) {
                $this->queue->putBack($job, $now);
            }
        }

        return $this->forget($ids);
    }

    public function forget(?array $ids): int
    {
        $count = 0;
        foreach ($this->jobs as $id => $job) {
            if ($ids === null || \in_array($job->id, $ids, true)) {
                unset($this->jobs[$id]);
                ++$count;
            }
        }

        return $count;
    }

    public function forgetWhere(string $type, \Closure $which): int
    {
        $kept = array_filter($this->jobs, static fn(FailedJobView $job): bool => $job->type !== $type || !$which($job->payload));
        $forgotten = \count($this->jobs) - \count($kept);
        $this->jobs = $kept;

        return $forgotten;
    }

    public function prune(\DateTimeImmutable $before, array $keep = []): void
    {
        $this->jobs = array_filter($this->jobs, static fn(FailedJobView $job): bool => \in_array($job->type, $keep, true) || new \DateTimeImmutable($job->failedAt) >= $before);
    }
}

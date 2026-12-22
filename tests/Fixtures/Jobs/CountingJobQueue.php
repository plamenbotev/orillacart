<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\WaitingJobs;
use OrillaCart\Jobs\Application\JobQueue;

/**
 * A queue that counts what it was asked to read, then asks the queue it wraps: for tests of how often a screen
 * counts what waits.
 */
final class CountingJobQueue implements JobQueue
{
    /** @var array<string, int> how many times each read was asked, by method */
    public array $reads = [];

    public function __construct(private readonly JobQueue $queue) {}

    public function push(array $jobs, \DateTimeImmutable $now): void
    {
        $this->queue->push($jobs, $now);
    }

    public function add(NewJob $job, \DateTimeImmutable $now): bool
    {
        return $this->queue->add($job, $now);
    }

    public function cancel(string $type, string $uniqueKey, \DateTimeImmutable $now): bool
    {
        return $this->queue->cancel($type, $uniqueKey, $now);
    }

    public function forgetMentioning(string $type, string $email, ?string $unless = null): int
    {
        return $this->queue->forgetMentioning($type, $email, $unless);
    }

    public function forgetWith(string $type, array $having): int
    {
        return $this->queue->forgetWith($type, $having);
    }

    public function claim(array $queues, int $limit, string $worker, \DateTimeImmutable $now, \DateTimeImmutable $lockedUntil): array
    {
        return $this->queue->claim($queues, $limit, $worker, $now, $lockedUntil);
    }

    public function hold(array $jobs, \DateTimeImmutable $until): void
    {
        $this->queue->hold($jobs, $until);
    }

    public function complete(array $jobs): void
    {
        $this->queue->complete($jobs);
    }

    public function reschedule(QueuedJob $job, \DateTimeImmutable $at): void
    {
        $this->queue->reschedule($job, $at);
    }

    public function retry(QueuedJob $job, string $error, \DateTimeImmutable $at): void
    {
        $this->queue->retry($job, $error, $at);
    }

    public function fail(QueuedJob $job, string $error, \DateTimeImmutable $at): void
    {
        $this->queue->fail($job, $error, $at);
    }

    public function record(array $byType, \DateTimeImmutable $hour): void
    {
        $this->queue->record($byType, $hour);
    }

    public function pending(string $type): int
    {
        $this->read(__FUNCTION__);

        return $this->queue->pending($type);
    }

    public function waitingByQueue(\DateTimeImmutable $now): array
    {
        $this->read(__FUNCTION__);

        return $this->queue->waitingByQueue($now);
    }

    public function waitingByType(\DateTimeImmutable $now): array
    {
        $this->read(__FUNCTION__);

        return $this->queue->waitingByType($now);
    }

    public function waitingOfType(string $type, \DateTimeImmutable $now): WaitingJobs
    {
        $this->read(__FUNCTION__);

        return $this->queue->waitingOfType($type, $now);
    }

    public function scheduled(\DateTimeImmutable $now, int $limit): array
    {
        $this->read(__FUNCTION__);

        return $this->queue->scheduled($now, $limit);
    }

    public function history(\DateTimeImmutable $since): array
    {
        $this->read(__FUNCTION__);

        return $this->queue->history($since);
    }

    public function pruneStats(\DateTimeImmutable $before): void
    {
        $this->queue->pruneStats($before);
    }

    private function read(string $method): void
    {
        $this->reads[$method] = ($this->reads[$method] ?? 0) + 1;
    }
}

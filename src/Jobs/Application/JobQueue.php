<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobCounts;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\ScheduledJobView;
use OrillaCart\Jobs\Application\Dto\WaitingJobs;

/**
 * Where jobs wait. Pushing inside a database transaction makes the job part of it: a job about an order exists
 * only if the order does. Any number of workers claim at once, each different jobs, and counts an attempt as
 * it claims, so a worker that dies still used one. A worker slower than its lock may find a job taken over by
 * another: what it then says of that job (hold, complete, reschedule, retry, fail) changes nothing of it, as it is the
 * other's to settle.
 */
interface JobQueue
{
    /**
     * Adds the jobs. A job with a unique key whose type already has one pending counts up that one's version
     * and makes it due by the sooner of the two times, with its attempts reset. One that runs now is run again after,
     * at the time given: so a job can push itself for later. Its attempts start over once that run is settled, unless it
     * is to be retried: one that pushes itself and then fails, or stops its worker, is still given up in the end.
     *
     * @param list<NewJob> $jobs
     */
    public function push(array $jobs, \DateTimeImmutable $now): void;

    /**
     * Adds the keyed job unless its type has one with the key, pending or running; whether it was added. The one
     * there keeps its payload, version and time.
     */
    public function add(NewJob $job, \DateTimeImmutable $now): bool;

    /**
     * Removes the pending job of the type with this unique key, unless it is running now; whether one was removed.
     */
    public function cancel(string $type, string $uniqueKey, \DateTimeImmutable $now): bool;

    /**
     * Removes the jobs of the type whose payload has these values where they are here, however deep; how many.
     *
     * @param non-empty-array<array-key, mixed> $having
     */
    public function forgetWith(string $type, array $having): int;

    /**
     * Takes due jobs of the lanes (all lanes when none are named), oldest due first, for a while.
     *
     * @param list<string> $queues
     *
     * @return list<QueuedJob>
     */
    public function claim(array $queues, int $limit, string $worker, \DateTimeImmutable $now, \DateTimeImmutable $lockedUntil): array;

    /**
     * The worker keeps the jobs it claimed until then, as their handler needs that long; those it still has, without
     * the ones another worker took over or that were taken back.
     *
     * @param list<QueuedJob> $jobs
     *
     * @return list<QueuedJob>
     */
    public function hold(array $jobs, \DateTimeImmutable $until): array;

    /**
     * The jobs are done: they leave the queue, unless pushed again while they ran, which leaves them to run again.
     * Earlier failures of the same work (type and unique key) go too: what they left undone is done.
     *
     * @param list<QueuedJob> $jobs
     */
    public function complete(array $jobs): void;

    /** The job is done for now and is due again at $at, as a search document when a sale starts. */
    public function reschedule(QueuedJob $job, \DateTimeImmutable $at): void;

    /** The attempt failed; the job is tried again at $at. */
    public function retry(QueuedJob $job, string $error, \DateTimeImmutable $at): void;

    /** The job is given up: it moves to the failed jobs, for the shop to retry or delete. */
    public function fail(QueuedJob $job, string $error, \DateTimeImmutable $at): void;

    /**
     * Adds a run's counts to the hour's history, one statement per type.
     *
     * @param array<string, array{done: int, retried: int, failed: int, ms: int}> $byType
     */
    public function record(array $byType, \DateTimeImmutable $hour): void;

    /**
     * How many jobs of the type wait, due now or later.
     */
    public function pending(string $type): int;

    /**
     * What waits, per lane.
     *
     * @return array<string, WaitingJobs> by lane
     */
    public function waitingByQueue(\DateTimeImmutable $now): array;

    /**
     * What waits, per type.
     *
     * @return array<string, WaitingJobs> by type
     */
    public function waitingByType(\DateTimeImmutable $now): array;

    /** What waits of one type: read by its index alone, for a handler that asks after every batch. */
    public function waitingOfType(string $type, \DateTimeImmutable $now): WaitingJobs;

    /**
     * The jobs scheduled ahead, soonest first.
     *
     * @return list<ScheduledJobView>
     */
    public function scheduled(\DateTimeImmutable $now, int $limit): array;

    /**
     * The hourly counts since $since, per type, oldest first.
     *
     * @return list<JobCounts>
     */
    public function history(\DateTimeImmutable $since): array;

    /**
     * Deletes the hourly counts before $before.
     */
    public function pruneStats(\DateTimeImmutable $before): void;
}

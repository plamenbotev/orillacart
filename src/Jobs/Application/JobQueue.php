<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobCounts;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\ScheduledJobView;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Application\Dto\WaitingJobs;

/**
 * Where jobs wait. Pushing inside a database transaction makes the job part of it: a job about an order exists
 * only if the order does. Any number of workers take jobs at once, each different ones, as they start them, and an
 * attempt is counted then, so a worker that dies still used one. A worker slower than the time it had may find its job
 * taken over by another: what it then says of that job (complete, next, reschedule, retry, fail) changes nothing of it
 * and answers false, as it is the other's to settle.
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
     * Removes the jobs of the type whose payload is one of those, running ones too: one that runs now is not tried
     * again, nor kept as failed.
     *
     * @param \Closure(array<string, mixed>): bool $which given a job's payload
     *
     * @return int how many
     */
    public function forgetWhere(string $type, \Closure $which): int;

    /**
     * Takes the job due longest in the lanes (in all when none are named) for a worker that starts it now, and with
     * it, when its type runs many at once, as many more of the type as run together. Those are jobs never tried: one
     * tried before is taken alone.
     *
     * @param list<string>                   $queues
     * @param \Closure(string): StartedJob   $terms  how long jobs of a type are had for, and how many start together
     *
     * @return list<QueuedJob> of one type
     */
    public function claim(array $queues, string $worker, \DateTimeImmutable $now, \Closure $terms): array;

    /**
     * The job is done: it leaves the queue, unless pushed again while it ran, which leaves it to run again. An earlier
     * failure of the same work (type and unique key) goes too: what it left undone is done.
     */
    public function complete(QueuedJob $job): bool;

    /**
     * The job goes on with its next step, due now with fresh attempts; one pushed again while it ran keeps what was
     * pushed.
     *
     * @param array<string, mixed> $payload the step's
     */
    public function next(QueuedJob $job, array $payload, \DateTimeImmutable $now): bool;

    /** The job is done for now and is due again at $at, as a search document when a sale starts. */
    public function reschedule(QueuedJob $job, \DateTimeImmutable $at): bool;

    /** The attempt failed; the job is tried again at $at. */
    public function retry(QueuedJob $job, string $error, \DateTimeImmutable $at): bool;

    /**
     * The job is given up: it moves to the failed jobs, for the shop to retry or delete, in the place of an earlier
     * failure of the same work.
     */
    public function fail(QueuedJob $job, string $error, \DateTimeImmutable $at): bool;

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

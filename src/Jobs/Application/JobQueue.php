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
 * it claims, so a worker that dies still used one.
 */
interface JobQueue
{
    /**
     * Adds the jobs. A job with a unique key whose type already has one pending counts up that one's version
     * and makes it due by the sooner of the two times, with its attempts reset.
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
     * Removes the jobs of the type whose payload or last error holds the email of a person erased: the address
     * whole, in any case and form (Extension\Privacy\HeldEmail); how many. One that runs now goes too: its run ends,
     * and it is neither tried again nor kept as failed.
     *
     * @param string|null $unless a job whose payload has `true` under this key stays: it is about the erasure itself
     */
    public function forgetMentioning(string $type, string $email, ?string $unless = null): int;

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
     * The worker keeps the jobs it claimed until then, as their handler needs that long.
     *
     * @param list<QueuedJob> $jobs
     */
    public function hold(array $jobs, \DateTimeImmutable $until): void;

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

<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;

/**
 * Does one type of job, one at a time: a worker takes a job as it starts it, and settles it as it ends. One whose jobs
 * are far quicker done together is a BatchHandler. A worker can stop after the work and before the job is settled, so a
 * job may run again: the handler must see that it was done, or be DoneInATransaction. Tagged by the Kernel, so the
 * container finds every handler.
 */
interface JobHandler
{
    public const string TAG = 'orillacart.job_handler';

    /** The job type, unique: "search.index". */
    public static function type(): string;

    /** The lane its jobs wait in; workers can serve some lanes only: "search", "mail". */
    public static function queue(): string;

    /** How many times a job is started before it is failed for the shop to look at. */
    public function maxAttempts(): int;

    /** Seconds before trying again after the given failed attempt (1, 2, …); grow it, so a provider can recover. */
    public function retryAfter(int $attempt): int;

    /**
     * Seconds a worker has the job, or the batch, for: longer than the slowest takes, as another worker takes it over
     * after that. Longer than needed only delays taking over from a worker that died.
     */
    public function lockSeconds(): int;

    /** Does the job; null when it is done. One that throws is tried again later, while attempts last. */
    public function handle(QueuedJob $job): ?JobOutcome;

    /**
     * What a job is for, for the overview: "Order #1042: order received email".
     *
     * @param array<string, mixed> $payload
     */
    public function describe(array $payload, ?string $uniqueKey): string;
}

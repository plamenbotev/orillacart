<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\WaitingJobs;
use OrillaCart\Shared\Lifecycle\AfterResponse;
use Psr\Clock\ClockInterface;

/**
 * Where the shop's areas push work for later. Pushed inside a transaction, a job is part of it. A request that
 * pushed jobs runs a few from the lanes it pushed to after its response, where the server sends the response
 * first and unless long-running workers serve the lane; WP-Cron and workers run the rest. A cheap push does not
 * make a visitor's request work other lanes' imports or PDFs, and a request that pushed to many lanes (a checkout)
 * runs no more in all than one that pushed to one.
 */
final readonly class Jobs
{
    /** How many jobs of the lanes it pushed to a request runs after its response, at most, in all. */
    private const int AFTER_RESPONSE = 20;
    /** History kept: hourly counts, failed jobs, workers that stopped without a word. */
    private const string KEEP_STATS = '-90 days';
    private const string KEEP_FAILED = '-30 days';
    private const string KEEP_WORKERS = '-1 day';

    /** The lanes this request pushed to, for the work after its response. */
    private PushedLanes $pushedTo;

    public function __construct(
        private JobQueue $queue,
        private JobHandlers $handlers,
        private ClockInterface $clock,
        private AfterResponse $afterResponse,
        private JobRunner $runner,
        private JobWorkers $workers,
        private FailedJobs $failed,
        private WorkerRegistry $registry,
    ) {
        $this->pushedTo = new PushedLanes();
    }

    /**
     * @param array<string, mixed> $payload
     * @param string|null          $uniqueKey one pending job per type and key: pushing it again counts up its version
     *                                        and gives it this payload
     * @param \DateTimeImmutable|null $at     not before then; now when null
     */
    public function push(string $type, array $payload = [], ?string $uniqueKey = null, ?\DateTimeImmutable $at = null): void
    {
        $this->pushMany($type, [['key' => $uniqueKey, 'payload' => $payload]], $at);
    }

    /**
     * Many jobs of one type, in a few statements.
     *
     * @param list<array{key: ?string, payload: array<string, mixed>}> $jobs
     */
    public function pushMany(string $type, array $jobs, ?\DateTimeImmutable $at = null): void
    {
        if ($jobs === []) {
            return;
        }
        $queue = $this->handlers->get($type)::queue();
        $now = $this->clock->now();
        $this->queue->push(array_map(static fn(array $job): NewJob => new NewJob($queue, $type, $job['payload'], $job['key'], $at ?? $now), $jobs), $now);
        $this->wake($queue);
    }

    /**
     * The job, unless its type has one with the key already, waiting or running: that one keeps its payload, as a
     * job that walks pages in steps keeps its page. Whether it was added.
     *
     * @param array<string, mixed> $payload
     */
    public function pushUnlessQueued(string $type, array $payload, string $uniqueKey): bool
    {
        $queue = $this->handlers->get($type)::queue();
        $now = $this->clock->now();
        if (!$this->queue->add(new NewJob($queue, $type, $payload, $uniqueKey, $now), $now)) {
            return false;
        }
        $this->wake($queue);

        return true;
    }

    private function wake(string $queue): void
    {
        if (!$this->afterResponse->detaches()) {
            return;
        }
        $this->pushedTo->add($queue);
        // One piece of work for all the lanes, with one budget: deferred again, it is the same work.
        $this->afterResponse->defer(self::class, function (): void {
            $lanes = $this->workers->unserved($this->pushedTo->take());
            if ($lanes !== []) {
                $this->runner->work($lanes, self::AFTER_RESPONSE, 'request:' . getmypid());
            }
        });
    }

    /** Takes back the pending job of the type with this unique key, unless it runs now; whether there was one. */
    public function cancel(string $type, string $uniqueKey): bool
    {
        return $this->queue->cancel($type, $uniqueKey, $this->clock->now());
    }

    /**
     * Takes back the jobs of the type that hold the email of a person erased, whole and in any form; how many.
     *
     * @param string|null $unless a job whose payload has `true` under this key stays: it is about the erasure itself
     */
    public function forgetMentioning(string $type, string $email, ?string $unless = null): int
    {
        return $this->queue->forgetMentioning($type, $email, $unless);
    }

    /**
     * Takes back the jobs of the type whose payload has these values where they are here, however deep; how many.
     *
     * @param non-empty-array<array-key, mixed> $having
     */
    public function forgetWith(string $type, array $having): int
    {
        return $this->queue->forgetWith($type, $having);
    }

    /** How many jobs of the type wait, due now or later. */
    public function pending(string $type): int
    {
        return $this->queue->pending($type);
    }

    /** What of the type waits: due, running, waiting to be tried again, scheduled ahead. */
    public function waiting(string $type): WaitingJobs
    {
        return $this->queue->waitingOfType($type, $this->clock->now());
    }

    /**
     * The type's work not done yet: due, running, waiting to be tried again, or failed for good (until the shop
     * retries or forgets it). Jobs scheduled ahead on purpose are not counted. Ask this, not a sum of your own.
     */
    public function unfinished(string $type): int
    {
        return $this->waiting($type)->unfinished() + $this->failedCount($type);
    }

    /** How many of the type's jobs failed and wait to be retried. */
    public function failedCount(string $type): int
    {
        return $this->failed->count($type);
    }

    /**
     * The type's latest failed jobs, each with what it was for.
     *
     * @return list<FailedJobView>
     */
    public function failed(string $type, int $limit = 50): array
    {
        $handler = $this->handlers->get($type);

        return array_map(static fn(FailedJobView $job): FailedJobView => $job->about($handler->describe($job->payload, $job->uniqueKey)), $this->failed->list($type, $limit));
    }

    /**
     * Puts failed jobs back in their queue with fresh attempts.
     *
     * @param list<string>|null $ids null: all of them
     *
     * @return int how many
     */
    public function retryFailed(?array $ids): int
    {
        return $this->failed->retry($ids, $this->clock->now());
    }

    /**
     * @param list<string>|null $ids null: all of them
     *
     * @return int how many
     */
    public function forgetFailed(?array $ids): int
    {
        return $this->failed->forget($ids);
    }

    /** Trims the history, daily. */
    public function prune(): void
    {
        $now = $this->clock->now();
        $this->queue->pruneStats($now->modify(self::KEEP_STATS));
        $keep = array_values(array_filter($this->handlers->types(), fn(string $type): bool => $this->handlers->get($type) instanceof KeepsFailures));
        $this->failed->prune($now->modify(self::KEEP_FAILED), $keep);
        $this->registry->prune($now->modify(self::KEEP_WORKERS));
    }
}

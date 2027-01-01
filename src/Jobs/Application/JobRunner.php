<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\JobRun;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Takes the next due job, does it, settles it, and only then takes another: a worker never has a job it has not
 * started, so a slow job keeps none waiting and one that stops its worker costs no other job an attempt (design 28).
 * The jobs of a BatchHandler start together. A job that fails is tried again after its handler's wait while attempts
 * last, then failed for the shop to look at. WP-Cron, the end of requests and workers all run it, each job as nobody
 * and in the site's language.
 */
final readonly class JobRunner
{
    /** How long a job of a type no handler does is had for: only to fail it. */
    private const int UNKNOWN_SECONDS = 60;

    public function __construct(
        private JobQueue $queue,
        private JobHandlers $handlers,
        private LoadedEntities $entities,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private JobContext $context,
        private Transactions $transactions,
    ) {}

    /**
     * @param list<string>                    $queues the lanes to serve; none: every lane
     * @param int                             $limit  how many jobs, at most
     * @param (\Closure(StartedJob): void)|null $starts told of each job, or batch, before it runs
     * @param (\Closure(): bool)|null         $goesOn asked before each is taken: whether to take another
     */
    public function work(array $queues, int $limit, string $worker, ?\Closure $starts = null, ?\Closure $goesOn = null): JobRun
    {
        $since = $this->clock->now();
        $taken = 0;
        $stats = [];
        try {
            while ($taken < $limit && ($goesOn === null || $goesOn())) {
                $jobs = $this->queue->claim($queues, $worker, $this->clock->now(), fn(string $type): StartedJob => $this->terms($type, $limit - $taken));
                if ($jobs === []) {
                    break;
                }
                $taken += \count($jobs);
                $type = $jobs[0]->type;
                if ($starts !== null) {
                    $starts($this->terms($type, 1));
                }
                // Read what the job is about as it is now, not as this process loaded it before.
                $this->entities->forget();
                $started = microtime(true);
                $counts = $this->context->run(fn(): array => $this->start($type, $jobs));
                $counts['ms'] = (int) round((microtime(true) - $started) * 1000);
                $before = $stats[$type] ?? ['done' => 0, 'retried' => 0, 'failed' => 0, 'ms' => 0];
                $stats[$type] = ['done' => $before['done'] + $counts['done'], 'retried' => $before['retried'] + $counts['retried'], 'failed' => $before['failed'] + $counts['failed'], 'ms' => $before['ms'] + $counts['ms']];
            }
        } finally {
            if ($stats !== []) {
                $this->queue->record($stats, $since->setTime((int) $since->format('H'), 0));
            }
        }

        return new JobRun(array_sum(array_column($stats, 'done')), array_sum(array_column($stats, 'retried')), array_sum(array_column($stats, 'failed')));
    }

    /** How jobs of the type are taken. */
    private function terms(string $type, int $room): StartedJob
    {
        try {
            $handler = $this->handlers->get($type);
        } catch (\LogicException) {
            return new StartedJob($type, self::UNKNOWN_SECONDS);
        }

        return new StartedJob($type, $handler->lockSeconds(), $handler instanceof BatchHandler ? max(1, min($room, $handler->batchSize())) : 1);
    }

    /**
     * @param non-empty-list<QueuedJob> $jobs of one type; several only for a BatchHandler
     *
     * @return array{done: int, retried: int, failed: int}
     */
    private function start(string $type, array $jobs): array
    {
        $counts = ['done' => 0, 'retried' => 0, 'failed' => 0];
        try {
            $handler = $this->handlers->get($type);
        } catch (\LogicException $e) {
            foreach ($jobs as $job) {
                $counts['failed'] += $this->queue->fail($job, $e->getMessage(), $this->clock->now()) ? 1 : 0;
            }

            return $counts;
        }
        foreach ($this->outcomes($handler, $jobs) as [$job, $outcome]) {
            try {
                $settled = $outcome instanceof JobOutcome ? $this->settle($handler, $job, $outcome) : $outcome;
                if ($settled !== null) {
                    ++$counts[$settled];
                } else {
                    $this->logger->warning('Job {type} {key} ran longer than the {seconds} seconds it had, and another worker took it over.', ['type' => $job->type, 'key' => $job->uniqueKey ?? $job->id, 'seconds' => $handler->lockSeconds()]);
                }
            } catch (\Throwable $e) {
                // Still this worker's until its time is up, then it runs again; the others go on.
                $this->logger->error('The end of job {type} {key} could not be saved, so it will run again: {message}', ['type' => $job->type, 'key' => $job->uniqueKey ?? $job->id, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }
        if ($handler instanceof HearsWhenSettled) {
            try {
                $handler->settled();
            } catch (\Throwable $e) {
                $this->logger->error('What follows the jobs of {type} failed: {message}', ['type' => $type, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }

        return $counts;
    }

    /**
     * Does the jobs; what became of each: the outcome to settle, or what it counts as when it was settled with its work.
     *
     * @param non-empty-list<QueuedJob> $jobs
     *
     * @return list<array{QueuedJob, JobOutcome|'done'|'retried'|'failed'|null}>
     */
    private function outcomes(JobHandler $handler, array $jobs): array
    {
        $job = $jobs[0];
        // Started more often than its attempts allow, and never settled: its worker stopped each time.
        if ($job->attempts > $handler->maxAttempts()) {
            return [[$job, JobOutcome::fail(\sprintf('Not finished in %d attempts: its worker stopped while running it.', $handler->maxAttempts()))]];
        }
        try {
            if ($handler instanceof BatchHandler && \count($jobs) > 1) {
                $outcomes = $handler->handleMany($jobs);

                return array_map(static fn(QueuedJob $job): array => [$job, $outcomes[$job->id] ?? JobOutcome::done()], $jobs);
            }

            return [[$job, $handler instanceof DoneInATransaction ? $this->together($handler, $job) : $handler->handle($job) ?? JobOutcome::done()]];
        } catch (\Throwable $e) {
            $this->logger->error(\count($jobs) > 1 ? '{count} jobs of {type} failed together, so each is tried again on its own: {message}' : 'Job {type} {key} failed: {message}', ['count' => \count($jobs), 'type' => $job->type, 'key' => $job->uniqueKey ?? $job->id, 'message' => $e->getMessage(), 'exception' => $e]);

            return array_map(static fn(QueuedJob $job): array => [$job, JobOutcome::retry($e->getMessage())], $jobs);
        }
    }

    /**
     * The job's work and its end in one transaction. Nothing of a work that did not succeed is kept, nor of one whose
     * job another worker has by now: that one does it.
     *
     * @return JobOutcome|'done'|'retried'|'failed'|null
     */
    private function together(JobHandler $handler, QueuedJob $job): JobOutcome|string|null
    {
        try {
            return $this->transactions->run(function () use ($handler, $job): string {
                $outcome = $handler->handle($job) ?? JobOutcome::done();
                if ($outcome->isRetry() || $outcome->isFailure()) {
                    throw new NotDone($outcome);
                }

                return $this->settle($handler, $job, $outcome) ?? throw new NotDone(null);
            });
        } catch (NotDone $e) {
            return $e->outcome;
        }
    }

    /**
     * Writes a job's outcome to the queue.
     *
     * @return 'done'|'retried'|'failed'|null what it counts as; null when the job is no longer this worker's
     */
    private function settle(JobHandler $handler, QueuedJob $job, JobOutcome $outcome): ?string
    {
        $now = $this->clock->now();
        if ($outcome->isDone()) {
            return $this->queue->complete($job) ? 'done' : null;
        }
        if ($outcome->isNext()) {
            return $this->queue->next($job, $outcome->payload, $now) ? 'done' : null;
        }
        if ($outcome->isRescheduled() && $outcome->at !== null) {
            return $this->queue->reschedule($job, $outcome->at) ? 'done' : null;
        }
        if ($outcome->isRetry() && $job->attempts < $handler->maxAttempts()) {
            return $this->queue->retry($job, self::kept($outcome->error), $now->modify(\sprintf('+%d seconds', max(1, $handler->retryAfter($job->attempts))))) ? 'retried' : null;
        }

        return $this->fail($handler, $job, self::kept($outcome->error)) ? 'failed' : null;
    }

    /** The job failed for good: kept as failed, unless its handler says it must not be (LeavesNoFailedJob). */
    private function fail(JobHandler $handler, QueuedJob $job, string $error): bool
    {
        if ($handler instanceof LeavesNoFailedJob && $handler->leavesNoFailedJob($job)) {
            $this->logger->error('{job} failed and is not kept, as it holds what the shop was asked to forget: {error}', ['job' => $handler->describe($job->payload, $job->uniqueKey), 'error' => $error]);

            return $this->queue->complete($job);
        }

        return $this->queue->fail($job, $error, $this->clock->now());
    }

    /**
     * An error as the queue keeps it, for the shop to read for weeks: a message from deep down (a template, the
     * database) can carry a customer's email address, which it does not need.
     */
    private static function kept(string $error): string
    {
        return mb_substr((string) preg_replace('/[^\s@<>"\'(),;:]+@[^\s@<>"\'(),;:]+\.[a-z]{2,}/i', '[email]', $error), 0, 2000);
    }
}

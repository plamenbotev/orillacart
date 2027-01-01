<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\JobRun;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Shared\Persistence\LoadedEntities;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Claims due jobs and hands them to their handlers, type by type, in batches. Each job is settled as soon as its
 * handler reports it finished (JobProgress), or when the batch returns for the rest, and the jobs still to run are
 * held on meanwhile, so a slow batch is neither taken over by another worker while it runs nor lost whole when
 * its worker is killed. A handler that throws has its batch run again job by job, so only the bad job is retried;
 * a job is retried after its handler's wait while attempts last, then failed for the shop to look at. WP-Cron,
 * the end of requests and workers all run it, each job as nobody and in the site's language.
 */
final readonly class JobRunner
{
    /** How long a worker holds what it claimed until it runs it; one that dies leaves it to others after this. */
    public const int LOCK_SECONDS = 300;

    public function __construct(
        private JobQueue $queue,
        private JobHandlers $handlers,
        private LoadedEntities $entities,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private JobContext $context,
    ) {}

    /**
     * @param list<string>                         $queues  the lanes to serve; none: every lane
     * @param (\Closure(list<QueuedJob>): void)|null $claimed told what was claimed, before it runs
     */
    public function work(array $queues, int $limit, string $worker, ?\Closure $claimed = null): JobRun
    {
        $now = $this->clock->now();
        $jobs = $this->queue->claim($queues, $limit, $worker, $now, $now->modify(\sprintf('+%d seconds', self::LOCK_SECONDS)));
        if ($jobs === []) {
            return new JobRun();
        }
        if ($claimed !== null) {
            $claimed($jobs);
        }
        // Read what the jobs are about as it is now, not as this process loaded it before.
        $this->entities->forget();

        $byType = [];
        foreach ($jobs as $job) {
            $byType[$job->type][] = $job;
        }
        // The types not run yet keep the claim's hold while the earlier ones run, for as long as that takes.
        $waiting = new Hold($this->queue, $jobs, $now->modify(\sprintf('+%d seconds', self::LOCK_SECONDS)), self::LOCK_SECONDS);
        $stats = [];
        $done = $retried = $failed = 0;
        foreach ($byType as $type => $group) {
            $waiting->release($group);
            $started = microtime(true);
            $counts = $this->context->run(fn(): array => $this->runType((string) $type, $group, $waiting));
            $stats[(string) $type] = $counts + ['ms' => (int) round((microtime(true) - $started) * 1000)];
            $done += $counts['done'];
            $retried += $counts['retried'];
            $failed += $counts['failed'];
        }
        $this->queue->record($stats, $now->setTime((int) $now->format('H'), 0));

        return new JobRun($done, $retried, $failed);
    }

    /**
     * @param non-empty-list<QueuedJob> $jobs
     * @param Hold                      $waiting the jobs of the types still to run
     *
     * @return array{done: int, retried: int, failed: int}
     */
    private function runType(string $type, array $jobs, Hold $waiting): array
    {
        try {
            $handler = $this->handlers->get($type);
        } catch (\LogicException $e) {
            foreach ($jobs as $job) {
                $this->queue->fail($job, $e->getMessage(), $this->clock->now());
            }

            return ['done' => 0, 'retried' => 0, 'failed' => \count($jobs)];
        }

        $held = new Hold($this->queue, $jobs, $this->clock->now(), $handler->lockSeconds());
        $held->renew($this->clock->now());
        $waiting->extend($this->clock->now(), $handler->lockSeconds());

        // A job claimed more often than its attempts allow was never finished: its worker stopped mid-way.
        $runnable = [];
        $counts = ['done' => 0, 'retried' => 0, 'failed' => 0];
        foreach ($jobs as $job) {
            if ($held->lost($job)) {
                $this->leftToAnother($job);
            } elseif ($job->attempts > $handler->maxAttempts()) {
                $this->fail($handler, $job, \sprintf('Not finished in %d attempts: its worker stopped while running it.', $handler->maxAttempts()));
                $held->release([$job]);
                ++$counts['failed'];
            } else {
                $runnable[] = $job;
            }
        }
        if ($runnable === []) {
            return $counts;
        }
        $settle = function (QueuedJob $job, JobOutcome $outcome) use ($handler, $held, &$counts): void {
            $held->release([$job]);
            ++$counts[$this->settle($handler, $job, $outcome)];
        };
        // Once a job is reported the next one starts: the jobs still to run get a full lock again.
        $holdOn = function () use ($held, $waiting, $handler): void {
            $now = $this->clock->now();
            $held->renew($now);
            $waiting->extend($now, $handler->lockSeconds());
        };

        $progress = new JobProgress($settle, $holdOn, $held->lost(...));
        try {
            $outcomes = $handler->handle($runnable, $progress);
        } catch (\Throwable $e) {
            // One job spoiled the batch: the rest run one by one, so only that one is retried.
            $this->logger->warning('A batch of {type} jobs failed, so each runs on its own: {message}', ['type' => $type, 'message' => $e->getMessage(), 'exception' => $e]);
            $outcomes = [];
            foreach ($runnable as $job) {
                if ($progress->reported($job)) {
                    continue;
                }
                try {
                    $holdOn();
                    if ($held->lost($job)) {
                        continue;
                    }
                    $outcomes += $handler->handle([$job], $progress);
                } catch (\Throwable $e) {
                    $this->logger->error('Job {type} {key} failed: {message}', ['type' => $type, 'key' => $job->uniqueKey ?? $job->id, 'message' => $e->getMessage(), 'exception' => $e]);
                    $outcomes[$job->id] = JobOutcome::retry($e->getMessage());
                }
            }
        }

        // The batch returned: the jobs it did not report are only being settled, so no lock is renewed for them.
        $held->release($runnable);
        foreach ($runnable as $job) {
            if ($progress->reported($job)) {
                continue;
            }
            if ($held->lost($job)) {
                $this->leftToAnother($job);
            } else {
                $progress->done($job, $outcomes[$job->id] ?? null);
            }
        }

        return $counts;
    }

    private function leftToAnother(QueuedJob $job): void
    {
        $this->logger->warning('Job {type} {key} was not run here: another worker took it over, as what ran before it took longer than its lock, or it was taken back.', ['type' => $job->type, 'key' => $job->uniqueKey ?? $job->id]);
    }

    /**
     * Writes a job's outcome to the queue.
     *
     * @return 'done'|'retried'|'failed' what it counts as
     */
    private function settle(JobHandler $handler, QueuedJob $job, JobOutcome $outcome): string
    {
        $now = $this->clock->now();
        if ($outcome->isDone()) {
            $this->queue->complete([$job]);

            return 'done';
        }
        if ($outcome->isRescheduled() && $outcome->at !== null) {
            $this->queue->reschedule($job, $outcome->at);

            return 'done';
        }
        if ($outcome->isRetry() && $job->attempts < $handler->maxAttempts()) {
            $this->queue->retry($job, self::kept($outcome->error), $now->modify(\sprintf('+%d seconds', max(1, $handler->retryAfter($job->attempts)))));

            return 'retried';
        }
        $this->fail($handler, $job, self::kept($outcome->error));

        return 'failed';
    }

    /** The job failed for good: kept as failed, unless its handler says it must not be (LeavesNoFailedJob). */
    private function fail(JobHandler $handler, QueuedJob $job, string $error): void
    {
        if ($handler instanceof LeavesNoFailedJob && $handler->leavesNoFailedJob($job)) {
            $this->logger->error('{job} failed and is not kept, as it holds what the shop was asked to forget: {error}', ['job' => $handler->describe($job->payload, $job->uniqueKey), 'error' => $error]);
            $this->queue->complete([$job]);

            return;
        }
        $this->queue->fail($job, $error, $this->clock->now());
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

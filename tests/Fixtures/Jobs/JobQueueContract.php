<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What every queue of jobs does, MySQL's and the tests' alike (design 79, PLAN 1068): workers take different jobs,
 * a job pushed again while it ran runs again, a held job stays taken, a dead worker's jobs are taken over, and a
 * job given up waits among the failed ones until the shop retries it.
 */
abstract class JobQueueContract extends TestCase
{
    protected \DateTimeImmutable $now;
    protected \DateTimeImmutable $lockedUntil;

    abstract protected function queue(): JobQueue;

    abstract protected function failed(): FailedJobs;

    /** Runs the work in one of the shop's transactions; it is rolled back when the work throws. */
    abstract protected function inTransaction(\Closure $work): mixed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = new \DateTimeImmutable('2030-01-01 12:00:00');
        $this->lockedUntil = $this->now->modify('+5 minutes');
    }

    public function testWorkersTakeDifferentJobsAndAJobPushedWhileRunningRunsAgain(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1'), $this->job('2')], $this->now);

        $first = $queue->claim(['test'], 1, 'one', $this->now, $this->lockedUntil);
        $second = $queue->claim(['test'], 10, 'two', $this->now, $this->lockedUntil);
        self::assertSame(['1'], self::keys($first));
        self::assertSame(['2'], self::keys($second), 'the first one is taken');
        self::assertSame([], $queue->claim(['test'], 10, 'three', $this->now, $this->lockedUntil));
        self::assertSame([], $queue->claim(['other'], 10, 'three', $this->now->modify('+1 hour'), $this->lockedUntil), 'another lane');

        $queue->push([$this->job('1')], $this->now);
        $queue->complete($first);
        $again = $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil);
        self::assertSame([['1', 2]], array_map(static fn(QueuedJob $job): array => [$job->uniqueKey, $job->version], $again), 'it changed while it ran');
        $queue->complete($again);
        $queue->reschedule($second[0], $this->now->modify('+1 day'));

        $waiting = $queue->waitingByQueue($this->now)['test'];
        self::assertSame([0, 0, 1], [$waiting->due, $waiting->running, $waiting->later], 'one waits for its sale');
        self::assertSame(1, $queue->pending('test.job'));
    }

    public function testWhatWaitsOfOneTypeIsCountedAsTheOverviewCountsIt(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1'), $this->job('2'), $this->job('3')], $this->now);
        $claimed = $queue->claim(['test'], 1, 'one', $this->now, $this->lockedUntil);
        $queue->reschedule($queue->claim(['test'], 1, 'two', $this->now, $this->lockedUntil)[0], $this->now->modify('+1 day'));

        $waiting = $queue->waitingOfType('test.job', $this->now);
        self::assertSame([1, 1, 1], [$waiting->due, $waiting->running, $waiting->later]);
        self::assertEquals($queue->waitingByType($this->now)['test.job'], $waiting, 'as the overview counts it');
        $none = $queue->waitingOfType('test.none', $this->now);
        self::assertSame([0, 0, 0], [$none->due, $none->running, $none->later]);
        self::assertCount(1, $claimed);
    }

    public function testAKeyPushedAgainTakesTheNewPayloadAndAHeldJobStaysTaken(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1', ['price' => '10'])], $this->now);
        $queue->push([$this->job('1', ['price' => '12'])], $this->now);

        $claimed = $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil);
        self::assertSame([['price' => '12']], array_map(static fn(QueuedJob $job): array => $job->payload, $claimed));

        $queue->hold($claimed, $this->lockedUntil->modify('+1 hour'));
        self::assertSame([], $queue->claim(['test'], 10, 'two', $this->lockedUntil, $this->lockedUntil->modify('+5 minutes')), 'its worker holds it longer');
    }

    public function testAJobThatPushesItselfForLaterWaitsUntilThen(): void
    {
        $queue = $this->queue();
        [$soon, $tomorrow] = [$this->now->modify('+1 hour'), $this->now->modify('+1 day')];
        $later = static fn(\DateTimeImmutable $at): NewJob => new NewJob('test', 'test.job', [], '1', $at);
        $claim = fn(\DateTimeImmutable $at): array => $queue->claim(['test'], 10, 'one', $at, $at->modify('+5 minutes'));

        $queue->push([$later($this->now)], $this->now);
        $runs = $claim($this->now);
        $queue->push([$later($tomorrow)], $this->now);
        $queue->complete($runs);
        self::assertSame([], $claim($soon), 'and not at once, for ever');
        self::assertCount(1, $runs = $claim($tomorrow));

        // Of two pushes while it runs, the sooner counts.
        $queue->push([$later($tomorrow->modify('+1 hour'))], $tomorrow);
        $queue->push([$later($tomorrow->modify('+1 day'))], $tomorrow);
        $queue->complete($runs);
        self::assertCount(1, $runs = $claim($tomorrow->modify('+1 hour')));

        // It failed after it pushed itself: what it did not do is tried again soon.
        $at = $tomorrow->modify('+1 hour');
        $queue->push([$later($at->modify('+1 day'))], $at);
        $queue->retry($runs[0], 'It broke.', $at->modify('+10 minutes'));
        self::assertCount(1, $claim($at->modify('+10 minutes')));
    }

    public function testJobsWithoutAKeyAreEachKeptAndAStaleLockIsTakenOver(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job(null), $this->job(null)], $this->now);
        self::assertCount(2, $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil));

        $taken = $queue->claim(['test'], 10, 'two', $this->lockedUntil, $this->lockedUntil->modify('+5 minutes'));
        self::assertSame([2, 2], array_map(static fn(QueuedJob $job): int => $job->attempts, $taken), 'its worker died: each used an attempt');
    }

    /**
     * PLAN 1553: a worker slower than its lock settled, freed or held on the job another had taken over since, so a
     * third could take it while the second ran it.
     *
     * @param \Closure(JobQueue, QueuedJob, \DateTimeImmutable): mixed $settle
     */
    #[DataProvider('whatAWorkerDoesWithItsJob')]
    public function testAWorkerWhoseJobWasTakenOverNoLongerChangesIt(\Closure $settle, bool $pushed): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1')], $this->now);
        $slow = $queue->claim(['test'], 1, 'cron:7', $this->now, $this->lockedUntil)[0];
        if ($pushed) {
            $queue->push([$this->job('1')], $this->now);
        }
        // The same name, as workers of two servers may have: each claim is one of its own all the same.
        $until = $this->lockedUntil->modify('+5 minutes');
        $taken = $queue->claim(['test'], 1, 'cron:7', $this->lockedUntil, $until);
        self::assertCount(1, $taken);

        $settle($queue, $slow, $this->lockedUntil->modify('+1 hour'));

        self::assertSame(1, $queue->pending('test.job'), 'still there');
        self::assertSame(0, $this->failed()->count('test.job'));
        self::assertSame([], $queue->claim(['test'], 1, 'three', $until->modify('-1 second'), $until), 'the second worker has it');
        $died = $queue->claim(['test'], 1, 'three', $until, $until->modify('+5 minutes'));
        self::assertCount(1, $died, 'until its own lock ends, not the first one\'s');
        $queue->complete($died);
        self::assertSame(0, $queue->pending('test.job'));
    }

    /** @return iterable<string, array{\Closure(JobQueue, QueuedJob, \DateTimeImmutable): mixed, bool}> */
    public static function whatAWorkerDoesWithItsJob(): iterable
    {
        $ways = [
            'done' => static function (JobQueue $queue, QueuedJob $job, \DateTimeImmutable $at): void {
                $queue->complete([$job]);
            },
            'due again' => static function (JobQueue $queue, QueuedJob $job, \DateTimeImmutable $at): void {
                $queue->reschedule($job, $at);
            },
            'to retry' => static function (JobQueue $queue, QueuedJob $job, \DateTimeImmutable $at): void {
                $queue->retry($job, 'Timeout', $at);
            },
            'failed' => static function (JobQueue $queue, QueuedJob $job, \DateTimeImmutable $at): void {
                $queue->fail($job, 'Broken', $at);
            },
            'held on' => static fn(JobQueue $queue, QueuedJob $job, \DateTimeImmutable $at): mixed => $queue->hold([$job], $at),
        ];
        foreach ($ways as $name => $way) {
            yield $name => [$way, false];
            yield "{$name}, pushed again meanwhile" => [$way, true];
        }
    }

    /**
     * PLAN 1557: a job that pushes itself and then stops its worker, or fails, had fresh attempts each time and was
     * never given up.
     */
    public function testAPushWhileAJobRunsGivesItFreshAttemptsOnlyOnceThatRunIsSettled(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1')], $this->now);
        $queue->claim(['test'], 1, 'one', $this->now, $this->lockedUntil);
        $queue->push([$this->job('1')], $this->now);

        $at = $this->lockedUntil;
        $second = $queue->claim(['test'], 1, 'two', $at, $at->modify('+5 minutes'))[0];
        self::assertSame(2, $second->attempts, 'its worker died');
        $queue->push([$this->job('1')], $at);
        $queue->retry($second, 'It broke.', $at);
        $third = $queue->claim(['test'], 1, 'three', $at, $at->modify('+5 minutes'))[0];
        self::assertSame(3, $third->attempts, 'it failed');

        $queue->push([$this->job('1')], $at);
        $queue->complete([$third]);
        self::assertSame(1, $queue->claim(['test'], 1, 'four', $at, $at->modify('+5 minutes'))[0]->attempts, 'done: what was pushed since is work of its own');
    }

    public function testAPendingJobIsCancelledByItsKey(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1'), $this->job('3')], $this->now);

        self::assertTrue($queue->cancel('test.job', '1', $this->now));
        self::assertFalse($queue->cancel('test.job', '1', $this->now), 'gone');
        self::assertSame(['3'], self::keys($queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil)));
    }

    public function testJobsAreTakenBackByWhatTheyWereGiven(): void
    {
        $queue = $this->queue();
        $queue->push([
            $this->job('1', ['call' => 'run', 'given' => ['loyalty', 'on order_paid']]),
            $this->job('2', ['call' => 'run', 'given' => ['other', '"loyalty"', 'loyalty']]),
            $this->job('3', ['call' => 'tell', 'given' => [7, 'ada@example.com']]),
        ], $this->now);

        self::assertSame(0, $queue->forgetWith('test.job', ['call' => 'run', 'given' => ['loy']]), 'the value whole');
        self::assertSame(0, $queue->forgetWith('test.job', ['given' => [0 => '7']]), 'a number is no text');
        self::assertSame(1, $queue->forgetWith('test.job', ['call' => 'run', 'given' => ['loyalty']]), 'where it is, not elsewhere');
        self::assertSame(['2', '3'], self::keys($queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil)));
    }

    /**
     * PLAN 1199: a job is pushed with the work that asks for it, in its transaction; when that work is rolled back,
     * the job goes with it. The tests' queue kept it, so a test could pass on a job that would never have run.
     */
    public function testAJobPushedInATransactionRolledBackIsGoneWithIt(): void
    {
        $queue = $this->queue();
        try {
            $this->inTransaction(function () use ($queue): never {
                $queue->push([$this->job('1')], $this->now);
                $queue->add($this->job('2'), $this->now);

                throw new \DomainException('The work that asked for it failed.');
            });
        } catch (\DomainException) {
        }
        self::assertSame(0, $queue->pending('test.job'), 'rolled back');

        $this->inTransaction(fn() => $queue->push([$this->job('1')], $this->now));
        self::assertSame(1, $queue->pending('test.job'), 'kept');
    }

    public function testAJobAddedUnlessQueuedLeavesTheOneThereAsItIs(): void
    {
        $queue = $this->queue();
        self::assertTrue($queue->add($this->job('1', ['after' => 0]), $this->now));
        $queue->push([$this->job('1', ['after' => 100])], $this->now);
        self::assertFalse($queue->add($this->job('1', []), $this->now), 'one waits with the key');

        $claimed = $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil);
        self::assertSame([[['after' => 100], 2]], array_map(static fn(QueuedJob $job): array => [$job->payload, $job->version], $claimed), 'its page and version kept');
        self::assertFalse($queue->add($this->job('1', []), $this->now), 'nor while it runs');
        $queue->complete($claimed);
        self::assertTrue($queue->add($this->job('1', []), $this->now), 'once it is done');
    }


    public function testAFailedJobWaitsUntilTheShopRetriesIt(): void
    {
        $queue = $this->queue();
        $failed = $this->failed();
        $queue->push([$this->job('7', ['order' => 7])], $this->now);
        $job = $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil)[0];
        $queue->retry($job, 'Timeout', $this->now->modify('+1 minute'));
        self::assertSame([], $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil), 'not yet');

        $job = $queue->claim(['test'], 10, 'one', $this->now->modify('+1 minute'), $this->lockedUntil)[0];
        self::assertSame(2, $job->attempts);
        $queue->fail($job, 'Still timing out', $this->now);
        self::assertSame(0, $queue->pending('test.job'));

        $list = $failed->list('test.job', 10);
        self::assertSame([['7', ['order' => 7], 'Still timing out', 2]], array_map(static fn($job): array => [$job->uniqueKey, $job->payload, $job->error, $job->attempts], $list));

        self::assertSame(1, $failed->retry([$list[0]->id], $this->now));
        self::assertSame(0, $failed->count('test.job'));
        $again = $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil);
        self::assertSame([[['order' => 7], 1]], array_map(static fn(QueuedJob $job): array => [$job->payload, $job->attempts], $again), 'with fresh attempts');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function job(?string $key, array $payload = []): NewJob
    {
        return new NewJob('test', 'test.job', $payload, $key, $this->now);
    }

    /**
     * @param list<QueuedJob> $jobs
     *
     * @return list<?string>
     */
    private static function keys(array $jobs): array
    {
        return array_map(static fn(QueuedJob $job): ?string => $job->uniqueKey, $jobs);
    }
}

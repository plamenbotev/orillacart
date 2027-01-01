<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\StartedJob;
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

        $first = $this->claim(['test'], 'one', $this->now);
        $second = $this->claim(['test'], 'two', $this->now);
        self::assertSame(['1'], self::keys($first));
        self::assertSame(['2'], self::keys($second), 'the first one is taken');
        self::assertSame([], $this->claim(['test'], 'three', $this->now));
        self::assertSame([], $this->claim(['other'], 'three', $this->now->modify('+1 hour')), 'another lane');

        $queue->push([$this->job('1')], $this->now);
        $queue->complete($first[0]);
        $again = $this->claim(['test'], 'one', $this->now);
        self::assertSame([['1', $first[0]->version + 1]], array_map(static fn(QueuedJob $job): array => [$job->uniqueKey, $job->version], $again), 'it changed while it ran');
        $queue->complete($again[0]);
        $queue->reschedule($second[0], $this->now->modify('+1 day'));

        $waiting = $queue->waitingByQueue($this->now)['test'];
        self::assertSame([0, 0, 1], [$waiting->due, $waiting->running, $waiting->later], 'one waits for its sale');
        self::assertSame(1, $queue->pending('test.job'));
    }

    public function testWhatWaitsOfOneTypeIsCountedAsTheOverviewCountsIt(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1'), $this->job('2'), $this->job('3')], $this->now);
        $claimed = $this->claim(['test'], 'one', $this->now);
        $queue->reschedule($this->claim(['test'], 'two', $this->now)[0], $this->now->modify('+1 day'));

        $waiting = $queue->waitingOfType('test.job', $this->now);
        self::assertSame([1, 1, 1], [$waiting->due, $waiting->running, $waiting->later]);
        self::assertEquals($queue->waitingByType($this->now)['test.job'], $waiting, 'as the overview counts it');
        $none = $queue->waitingOfType('test.none', $this->now);
        self::assertSame([0, 0, 0], [$none->due, $none->running, $none->later]);
        self::assertCount(1, $claimed);
    }

    public function testAKeyPushedAgainTakesTheNewPayload(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1', ['price' => '10'])], $this->now);
        $queue->push([$this->job('1', ['price' => '12'])], $this->now);

        $claimed = $this->claim(['test'], 'one', $this->now);
        self::assertSame([['price' => '12']], array_map(static fn(QueuedJob $job): array => $job->payload, $claimed));
    }

    public function testAJobThatPushesItselfForLaterWaitsUntilThen(): void
    {
        $queue = $this->queue();
        [$soon, $tomorrow] = [$this->now->modify('+1 hour'), $this->now->modify('+1 day')];
        $later = static fn(\DateTimeImmutable $at): NewJob => new NewJob('test', 'test.job', [], '1', $at);
        $claim = fn(\DateTimeImmutable $at): array => $this->claim(['test'], 'one', $at);

        $queue->push([$later($this->now)], $this->now);
        $runs = $claim($this->now);
        $queue->push([$later($tomorrow)], $this->now);
        $queue->complete($runs[0]);
        self::assertSame([], $claim($soon), 'and not at once, for ever');
        self::assertCount(1, $runs = $claim($tomorrow));

        // Of two pushes while it runs, the sooner counts.
        $queue->push([$later($tomorrow->modify('+1 hour'))], $tomorrow);
        $queue->push([$later($tomorrow->modify('+1 day'))], $tomorrow);
        $queue->complete($runs[0]);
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
        self::assertCount(2, $this->claim(['test'], 'one', $this->now, 10));

        $taken = [...$this->claim(['test'], 'two', $this->lockedUntil), ...$this->claim(['test'], 'two', $this->lockedUntil)];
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
        $slow = $this->claim(['test'], 'cron:7', $this->now)[0];
        if ($pushed) {
            $queue->push([$this->job('1')], $this->now);
        }
        // The same name, as workers of two servers may have: each claim is one of its own all the same.
        $until = $this->lockedUntil->modify('+5 minutes');
        $taken = $this->claim(['test'], 'cron:7', $this->lockedUntil);
        self::assertCount(1, $taken);

        $settle($queue, $slow, $this->lockedUntil->modify('+1 hour'));

        self::assertSame(1, $queue->pending('test.job'), 'still there');
        self::assertSame(0, $this->failed()->count('test.job'));
        self::assertSame([], $this->claim(['test'], 'three', $until->modify('-1 second')), 'the second worker has it');
        $died = $this->claim(['test'], 'three', $until);
        self::assertCount(1, $died, 'until its own lock ends, not the first one\'s');
        $queue->complete($died[0]);
        self::assertSame(0, $queue->pending('test.job'));
    }

    /** @return iterable<string, array{\Closure(JobQueue, QueuedJob, \DateTimeImmutable): mixed, bool}> */
    public static function whatAWorkerDoesWithItsJob(): iterable
    {
        $ways = [
            'done' => static function (JobQueue $queue, QueuedJob $job, \DateTimeImmutable $at): void {
                $queue->complete($job);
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
            'to go on' => static function (JobQueue $queue, QueuedJob $job, \DateTimeImmutable $at): void {
                $queue->next($job, ['after' => 1], $at);
            },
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
        $this->claim(['test'], 'one', $this->now);
        $queue->push([$this->job('1')], $this->now);

        $at = $this->lockedUntil;
        $second = $this->claim(['test'], 'two', $at)[0];
        self::assertSame(2, $second->attempts, 'its worker died');
        $queue->push([$this->job('1')], $at);
        $queue->retry($second, 'It broke.', $at);
        $third = $this->claim(['test'], 'three', $at)[0];
        self::assertSame(3, $third->attempts, 'it failed');

        $queue->push([$this->job('1')], $at);
        $queue->complete($third);
        self::assertSame(1, $this->claim(['test'], 'four', $at)[0]->attempts, 'done: what was pushed since is work of its own');
    }

    public function testAPendingJobIsCancelledByItsKey(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1'), $this->job('3')], $this->now);

        self::assertTrue($queue->cancel('test.job', '1', $this->now));
        self::assertFalse($queue->cancel('test.job', '1', $this->now), 'gone');
        self::assertSame(['3'], self::keys($this->claim(['test'], 'one', $this->now)));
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
        self::assertSame(['2', '3'], self::keys($this->claim(['test'], 'one', $this->now, 10)));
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

        $claimed = $this->claim(['test'], 'one', $this->now);
        self::assertSame([['after' => 100]], array_column($claimed, 'payload'), 'its page kept');
        self::assertFalse($queue->add($this->job('1', []), $this->now), 'nor while it runs');
        $queue->complete($claimed[0]);
        self::assertTrue($queue->add($this->job('1', []), $this->now), 'once it is done');
    }


    public function testAFailedJobWaitsUntilTheShopRetriesIt(): void
    {
        $queue = $this->queue();
        $failed = $this->failed();
        $queue->push([$this->job('7', ['order' => 7])], $this->now);
        $job = $this->claim(['test'], 'one', $this->now)[0];
        $queue->retry($job, 'Timeout', $this->now->modify('+1 minute'));
        self::assertSame([], $this->claim(['test'], 'one', $this->now), 'not yet');

        $job = $this->claim(['test'], 'one', $this->now->modify('+1 minute'))[0];
        self::assertSame(2, $job->attempts);
        $queue->fail($job, 'Still timing out', $this->now);
        self::assertSame(0, $queue->pending('test.job'));

        $list = $failed->list('test.job', 10);
        self::assertSame([['7', ['order' => 7], 'Still timing out', 2]], array_map(static fn($job): array => [$job->uniqueKey, $job->payload, $job->error, $job->attempts], $list));

        self::assertSame(1, $failed->retry([$list[0]->id], $this->now));
        self::assertSame(0, $failed->count('test.job'));
        $again = $this->claim(['test'], 'one', $this->now);
        self::assertSame([[['order' => 7], 1]], array_map(static fn(QueuedJob $job): array => [$job->payload, $job->attempts], $again), 'with fresh attempts');
    }

    /** PLAN 1558: of a type whose jobs run together, those never tried start together; one tried before, alone. */
    public function testJobsNeverTriedStartTogetherAndOneTriedBeforeAlone(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1'), $this->job('2'), $this->job('3'), $this->job('4')], $this->now);
        $queue->push([new NewJob('other', 'test.job', [], '5', $this->now), new NewJob('test', 'test.none', [], '6', $this->now)], $this->now);

        $died = $this->claim(['test'], 'one', $this->now, 3);
        self::assertSame(['1', '2', '3'], self::keys($died), 'of one type and lane');
        $at = $this->lockedUntil;
        self::assertSame(['1'], self::keys($this->claim(['test'], 'two', $at, 3)), 'it may be what stopped the worker');
        self::assertSame(['2'], self::keys($this->claim(['test'], 'two', $at, 3)));
        self::assertSame(['3'], self::keys($this->claim(['test'], 'two', $at, 3)));
        self::assertSame(['4'], self::keys($this->claim(['test'], 'two', $at, 3)));
    }

    public function testAStepGoesOnFromWhereItGotUnlessTheJobWasPushedMeanwhile(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1', ['after' => 0])], $this->now);
        self::assertTrue($queue->next($this->claim(['test'], 'one', $this->now)[0], ['after' => 500], $this->now));

        $second = $this->claim(['test'], 'one', $this->now)[0];
        self::assertSame([['after' => 500], 1], [$second->payload, $second->attempts]);
        $queue->push([$this->job('1', ['after' => 0])], $this->now);
        self::assertTrue($queue->next($second, ['after' => 1000], $this->now));
        $again = $this->claim(['test'], 'one', $this->now)[0];
        self::assertSame([['after' => 0], 1], [$again->payload, $again->attempts], 'what was asked for counts');
    }

    /** PLAN 1562: keys that differ in letter case or accents were one job, and a long one was cut without a word. */
    public function testKeysAreComparedExactlyHoweverLong(): void
    {
        $queue = $this->queue();
        $keys = ['AB', 'ab', 'Zoe', 'Zoë', 'end', 'end ', str_repeat('é', 200) . '1', str_repeat('é', 200) . '2'];
        $queue->push(array_map(fn(string $key): NewJob => $this->job($key, ['key' => $key]), $keys), $this->now);

        $claimed = $this->claim(['test'], 'one', $this->now, 10);

        self::assertEqualsCanonicalizing($keys, array_map(static fn(QueuedJob $job): mixed => $job->payload['key'], $claimed));
        foreach ($claimed as $job) {
            self::assertSame($job->uniqueKey, $this->job($job->uniqueKey)->uniqueKey, 'a key kept as its hash stays that');
        }
    }

    /** PLAN 1561: every failure of a job that came back was kept, and retrying them ran the older one's payload. */
    public function testOneFailureIsKeptOfEachWork(): void
    {
        $queue = $this->queue();
        foreach ([['price' => 1], ['price' => 2]] as $payload) {
            $queue->push([$this->job('1', $payload)], $this->now);
            $queue->fail($this->claim(['test'], 'one', $this->now)[0], 'Broken', $this->now);
        }

        $list = $this->failed()->list('test.job', 10);
        self::assertSame([['price' => 2]], array_column($list, 'payload'));
        $this->failed()->retry([$list[0]->id], $this->now);
        self::assertSame(['price' => 2], $this->claim(['test'], 'one', $this->now)[0]->payload);
    }

    /** PLAN 1559: what a transaction pushed is written at its end, and it reads the queue as if it were there already. */
    public function testATransactionReadsTheQueueWithWhatItPushed(): void
    {
        $queue = $this->queue();
        $this->inTransaction(function () use ($queue): void {
            $queue->push([$this->job('1', ['email' => 'ada']), $this->job('2', ['email' => 'bob']), $this->job('3')], $this->now);
            self::assertFalse($queue->add($this->job('1'), $this->now), 'there is one');
            self::assertSame(3, $queue->pending('test.job'));
            self::assertSame(3, $queue->waitingOfType('test.job', $this->now)->due);
            self::assertTrue($queue->cancel('test.job', '3', $this->now));
            self::assertFalse($queue->cancel('test.job', '3', $this->now));
            self::assertSame(1, $queue->forgetWhere('test.job', static fn(array $payload): bool => ($payload['email'] ?? null) === 'ada'));
            try {
                $this->inTransaction(function () use ($queue): never {
                    $queue->push([$this->job('4')], $this->now);
                    $queue->cancel('test.job', '2', $this->now);

                    throw new \DomainException('A part of it failed.');
                });
            } catch (\DomainException) {
            }
            $queue->push([$this->job('5')], $this->now);
        });

        self::assertSame(['2', '5'], self::keys($this->claim(['test'], 'one', $this->now, 10)), 'what the failed part did is undone');
    }

    /**
     * PLAN 1569: some hundred steps in any order, as requests and workers do them, on this queue and on one in memory:
     * both answer alike, nothing asked for is lost, no job is two workers' at once, none fails that was not started as
     * often as it may be.
     */
    #[DataProvider('seeds')]
    public function testAnyOrderOfStepsKeepsTheQueuesPromises(int $seed): void
    {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
        $model = new MemoryJobQueue();
        $sides = [[$this->queue(), $this->failed()], [$model, $model->failed]];
        $now = $this->now;
        $asked = 0;
        /** @var array<string, int> $latest what each key was last asked to do */
        $latest = [];
        /** @var list<array{QueuedJob, QueuedJob, \DateTimeImmutable}> $running */
        $running = [];
        $both = static function (\Closure $do) use ($sides): mixed {
            [$real, $memory] = [$do(...$sides[0]), $do(...$sides[1])];
            self::assertSame($memory, $real);

            return $memory;
        };
        $terms = static fn(string $type): StartedJob => new StartedJob($type, 60, $type === 'test.none' ? 3 : 1);
        for ($step = 0; $step < 150; ++$step) {
            $now = $now->modify('+' . $random->getInt(2, 20) . ' seconds');
            $what = $random->getInt(0, 9);
            $key = 'key-' . $random->getInt(1, 4);
            $type = $random->getInt(0, 1) === 0 ? 'test.job' : 'test.none';
            if ($what <= 2) {
                $job = new NewJob('test', $type, ['asked' => ++$asked], $key, $now->modify('+' . $random->getInt(0, 30) . ' seconds'));
                foreach ($sides as [$queue]) {
                    $queue->push([$job], $now);
                }
                $latest["{$type} {$key}"] = $asked;
            } elseif ($what === 3) {
                $job = new NewJob('test', $type, ['asked' => ++$asked], $key, $now);
                if ($both(static fn(JobQueue $queue): bool => $queue->add($job, $now)) === true) {
                    $latest["{$type} {$key}"] = $asked;
                }
            } elseif ($what <= 6) {
                $claims = [$sides[0][0]->claim(['test'], 'worker', $now, $terms), $model->claim(['test'], 'worker', $now, $terms)];
                self::assertSame(self::taken($claims[1]), self::taken($claims[0]), "seed {$seed}, step {$step}");
                foreach ($claims[1] as $at => $job) {
                    foreach ($running as [, $other, $until]) {
                        self::assertFalse($other->id === $job->id && $until > $now, 'another worker has it');
                    }
                    $running[] = [$claims[0][$at], $job, $now->modify('+60 seconds')];
                }
            } elseif ($what === 7 && $sides[1][1]->count() > 0) {
                $failed = array_map(static fn(array $side): FailedJobs => $side[1], $sides);
                foreach ($failed as $side) {
                    $side->retry([...array_column($side->list('test.job', 1), 'id')], $now);
                }
            } elseif ($running !== []) {
                // Some after their time is up: then the job may be another's, and what they say counts no more.
                $at = $random->getInt(0, \count($running) - 1);
                [$real, $memory] = $running[$at];
                array_splice($running, $at, 1);
                $how = $random->getInt(0, 4);
                if ($how >= 3 && $memory->attempts < 3) {
                    $how = 2;
                }
                $settle = static fn(JobQueue $queue, QueuedJob $job): bool => match ($how) {
                    0 => $queue->complete($job),
                    1 => $queue->next($job, $job->payload, $now),
                    2 => $queue->retry($job, 'Again', $now->modify('+5 seconds')),
                    default => $queue->fail($job, 'Broken', $now),
                };
                $settled = $settle($sides[1][0], $memory);
                self::assertSame($settled, $settle($sides[0][0], $real), "seed {$seed}, step {$step}");
                $name = "{$memory->type} {$memory->uniqueKey}";
                if ($settled && $how === 0 && $memory->payload['asked'] === ($latest[$name] ?? null)) {
                    unset($latest[$name]);
                }
            }
            self::assertEquals($sides[1][0]->waitingByType($now), array_intersect_key($sides[0][0]->waitingByType($now), ['test.job' => 0, 'test.none' => 0]), "seed {$seed}, step {$step}");
            foreach (['test.job', 'test.none'] as $of) {
                $both(static fn(JobQueue $queue, FailedJobs $failed): array => array_map(static fn(FailedJobView $job): array => [$job->uniqueKey, $job->payload, $job->attempts], $failed->list($of, 10)));
            }
            $kept = [];
            foreach ([...$model->jobs, ...array_map(static fn(FailedJobView $job): array => ['type' => $job->type, 'key' => $job->uniqueKey, 'payload' => $job->payload], $model->failed->jobs)] as $job) {
                $kept["{$job['type']} {$job['key']}"][] = $job['payload']['asked'];
            }
            foreach ($latest as $name => $number) {
                self::assertContains($number, $kept[$name] ?? [], "seed {$seed}, step {$step}: what was asked of {$name} last is not lost");
            }
        }
    }

    /**
     * PLAN 1571: an email asked for again a week later has the type and key of the first, which is marked sent: taken
     * for it, it would never go.
     */
    public function testTheSameWorkQueuedAgainOnceDoneIsNotTakenForTheFirst(): void
    {
        $queue = $this->queue();
        $queue->push([$this->job('1')], $this->now);
        $first = $this->claim(['test'], 'one', $this->now)[0];
        $queue->retry($first, 'down', $this->now);
        $again = $this->claim(['test'], 'one', $this->now)[0];
        self::assertSame($first->pushed(), $again->pushed(), 'tried again, it is the same');
        $queue->complete($again);

        $queue->push([$this->job('1')], $this->now);
        $second = $this->claim(['test'], 'one', $this->now)[0];
        self::assertNotSame($first->pushed(), $second->pushed());
        $queue->push([$this->job('1')], $this->now);
        $queue->complete($second);
        self::assertNotSame($second->pushed(), $this->claim(['test'], 'one', $this->now)[0]->pushed(), 'nor one pushed while it ran');
    }

    /**
     * @param list<QueuedJob> $jobs
     *
     * @return list<array{string, ?string, array<string, mixed>, int}>
     */
    private static function taken(array $jobs): array
    {
        return array_map(static fn(QueuedJob $job): array => [$job->type, $job->uniqueKey, $job->payload, $job->attempts], $jobs);
    }

    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 12) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    /**
     * What a worker starts on, had for five minutes.
     *
     * @param list<string> $queues
     *
     * @return list<QueuedJob>
     */
    private function claim(array $queues, string $worker, \DateTimeImmutable $now, int $most = 1): array
    {
        return $this->queue()->claim($queues, $worker, $now, static fn(string $type): StartedJob => new StartedJob($type, 300, $most));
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

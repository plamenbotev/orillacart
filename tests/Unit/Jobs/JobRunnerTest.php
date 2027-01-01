<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Jobs\Application\DoneInATransaction;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobWorkers;
use OrillaCart\Jobs\Application\TriesAsMail;
use OrillaCart\Tests\Fixtures\Jobs\BatchingHandler;
use OrillaCart\Tests\Fixtures\Jobs\RecordingHandler;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;

final class JobRunnerTest extends TestCase
{
    private TestJobs $test;
    private RecordingHandler $handler;
    private BatchingHandler $batching;

    protected function setUp(): void
    {
        $this->handler = new RecordingHandler();
        $this->test = new TestJobs()->with($this->handler, $this->batching = new BatchingHandler());
    }

    public function testJobsRunOneAfterAnotherAndLeaveTheQueue(): void
    {
        $this->push('a', 'b', 'c');

        $run = $this->test->runner->work([], 10, 'test');

        self::assertSame(3, $run->done);
        self::assertSame(['a', 'b', 'c'], $this->handler->ran);
        self::assertSame([], $this->test->queue->jobs);
        self::assertSame(3, array_values($this->test->queue->stats)[0]['test.record']['done'], 'counted for the hour');
    }

    /** PLAN 1558: a worker took ten jobs at once, so those behind a long one waited for it while other workers were idle. */
    public function testAWorkerHasOnlyTheJobItRunsForAsLongAsItsHandlerSaysAndOthersTakeTheRest(): void
    {
        $this->handler->lock = 1800;
        $this->push('a', 'b', 'c');
        $this->test->jobs->push(BatchingHandler::type(), [], 'z');
        $seen = [];
        $this->handler->during = function (QueuedJob $job) use (&$seen): void {
            $this->handler->during = null;
            $seen = [$this->test->queue->jobs[(int) $job->id]['lockedUntil'], array_column(array_filter($this->test->queue->jobs, static fn(array $one): bool => $one['claim'] === null), 'key')];
            $this->test->runner->work([], 10, 'other');
        };

        $this->test->runner->work([], 10, 'test');

        self::assertEquals([$this->test->clock->now()->modify('+1800 seconds'), ['b', 'c', 'z']], $seen);
        self::assertSame(['a', 'b', 'c'], $this->handler->ran);
        self::assertSame(2, $this->test->context->runs - 2, 'each job as nobody, in the site\'s language');
        self::assertSame([], $this->test->queue->jobs);
    }

    /** PLAN 1558: a job that stops its worker used up an attempt of every job claimed with it, and they failed without having run. */
    public function testAJobThatStopsItsWorkerEachTimeCostsNoOtherAnAttempt(): void
    {
        $this->push('poison', 'a', 'b');
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->handler->during = static function (QueuedJob $job): void {
                if ($job->uniqueKey === 'poison') {
                    \Fiber::suspend();
                }
            };
            $worker = new \Fiber(fn() => $this->test->runner->work([], 10, 'dies'));
            $worker->start();
            unset($worker);
            gc_collect_cycles();
            $this->test->clock->sleep(301);
        }

        $run = $this->test->runner->work([], 10, 'test');

        self::assertSame([2, 1], [$run->done, $run->failed]);
        self::assertSame(['poison'], array_column($this->test->queue->failed->jobs, 'uniqueKey'));
        self::assertSame(['poison', 'a', 'b'], array_values(array_unique($this->handler->ran)));
        self::assertCount(5, $this->handler->ran, 'the others once each');
    }

    public function testJobsOfABatchHandlerStartTogetherUpToItsSizeAndTheRunsRoom(): void
    {
        $this->pushTogether('a', 'b', 'c', 'd', 'e', 'f');

        self::assertSame(5, $this->test->runner->work([], 5, 'test')->done);
        self::assertSame([['a', 'b', 'c'], ['d', 'e']], $this->batching->batches);
    }

    public function testABatchThatFailsIsTriedAgainJobByJob(): void
    {
        $this->pushTogether('a', 'b', 'c');
        $this->batching->broken = ['b'];

        self::assertSame(3, $this->test->runner->work([], 10, 'test')->retried);
        self::assertCount(1, $this->batching->batches, 'not again at once');
        $this->test->clock->sleep(10);
        $run = $this->test->runner->work([], 10, 'test');

        self::assertSame([2, 1], [$run->done, $run->retried]);
        self::assertSame([['a', 'b', 'c'], ['a'], ['b'], ['c']], $this->batching->batches);
    }

    public function testAHandlerHearsOfItsJobsOnceTheyAreSettled(): void
    {
        $this->pushTogether('a', 'b');
        $left = [];
        $this->batching->whenSettled = function () use (&$left): void {
            $left[] = $this->test->jobs->unfinished(BatchingHandler::type());
        };

        $this->test->runner->work([], 10, 'test');

        self::assertSame([0], $left);
    }

    /** PLAN 1560: a step wrote where it got over a start asked for while it ran, and that start was lost. */
    public function testAJobInStepsGoesOnUnlessItWasAskedForAgain(): void
    {
        $this->test->jobs->push(RecordingHandler::type(), ['from' => 0], 'walk');
        $this->handler->outcomes['walk'] = JobOutcome::next(['from' => 500]);
        $this->test->runner->work([], 1, 'test');
        self::assertSame([['from' => 500]], array_column($this->test->queue->jobs, 'payload'));

        $this->handler->during = fn() => $this->test->jobs->push(RecordingHandler::type(), ['from' => 0], 'walk');
        $this->test->runner->work([], 1, 'test');

        self::assertSame([['from' => 0]], array_column($this->test->queue->jobs, 'payload'), 'it starts again');
    }

    /** PLAN 1568: what such a job changed was kept and the job run again, when its worker stopped before the job ended. */
    public function testAJobDoneInATransactionKeepsItsWorkOnlyWithItsEnd(): void
    {
        $handler = new class ($this->test) implements DoneInATransaction, JobHandler {
            use TriesAsMail;

            public bool $slow = true;

            public function __construct(private readonly TestJobs $test) {}

            public static function type(): string
            {
                return 'test.kept';
            }

            public function handle(QueuedJob $job): ?JobOutcome
            {
                $this->test->queue->push([new NewJob('test', RecordingHandler::type(), [], 'its work', $this->test->clock->now())], $this->test->clock->now());
                if ($this->slow) {
                    // Another worker has the job before this one ends it.
                    $this->slow = false;
                    $this->test->clock->sleep($this->lockSeconds());
                    $this->test->queue->claim(['mail'], 'other', $this->test->clock->now(), static fn(string $type): StartedJob => new StartedJob($type, 60));
                }

                return ($job->payload['refused'] ?? false) === true ? JobOutcome::retry('Not now') : null;
            }

            public function describe(array $payload, ?string $uniqueKey): string
            {
                return 'Kept';
            }
        };
        $this->test->with($handler);
        $this->test->jobs->push($handler::type(), [], 'one');

        self::assertSame(0, $this->test->runner->work(['mail'], 1, 'slow')->count());
        self::assertSame(['one'], array_column($this->test->queue->jobs, 'key'), 'nothing of the slow worker\'s is kept');

        $this->test->clock->sleep(60);
        self::assertSame(1, $this->test->runner->work(['mail'], 1, 'next')->done);
        self::assertSame(['its work'], array_column($this->test->queue->jobs, 'key'), 'done once');

        $this->test->queue->jobs = [];
        $this->test->jobs->push($handler::type(), ['refused' => true], 'two');
        self::assertSame(1, $this->test->runner->work(['mail'], 1, 'next')->retried);
        self::assertSame(['two'], array_column($this->test->queue->jobs, 'key'), 'nor of one to be tried again');
    }

    public function testARunStopsBetweenJobsWhenItIsToldTo(): void
    {
        $this->push('a', 'b');
        $started = [];

        $this->test->runner->work([], 10, 'test', static function (StartedJob $job) use (&$started): void {
            $started[] = [$job->type, $job->seconds];
        }, fn(): bool => $this->handler->ran === []);

        self::assertSame(['a'], $this->handler->ran);
        self::assertSame([['test.record', 300]], $started, 'told before it ran');
        self::assertSame(['b'], array_column($this->test->queue->jobs, 'key'));
        self::assertSame([0], array_column($this->test->queue->jobs, 'attempts'), 'and the next not even taken');
    }

    public function testPushingAKeyAgainBeforeItRunsKeepsOneJob(): void
    {
        $this->push('a', 'a', 'a');

        self::assertCount(1, $this->test->queue->jobs);
    }

    public function testPushingAKeyAgainGivesTheWaitingJobTheNewPayload(): void
    {
        $this->test->jobs->push(RecordingHandler::type(), ['price' => '10'], 'a');
        $this->test->jobs->push(RecordingHandler::type(), ['price' => '12'], 'a');

        self::assertSame([['price' => '12']], array_column(array_values($this->test->queue->jobs), 'payload'));
    }

    public function testAJobAnotherWorkerTookOverIsLeftToIt(): void
    {
        $this->handler->lock = 60;
        $this->push('a');
        $this->handler->during = function (): void {
            $this->test->clock->sleep(61);
            $this->test->queue->claim([], 'other', $this->test->clock->now(), static fn(string $type): StartedJob => new StartedJob($type, 300));
        };

        $run = $this->test->runner->work([], 10, 'test');

        self::assertSame(0, $run->count());
        self::assertSame(['a'], array_column($this->test->queue->jobs, 'key'), 'the other worker\'s now');
        self::assertSame(['warning'], array_column($this->test->logger->records, 'level'));
    }

    public function testWithoutAServerThatAnswersFirstARequestLeavesItsJobsToCron(): void
    {
        $this->test->detaches = false;
        $this->push('a');
        $this->test->endRequest();

        self::assertSame([], $this->handler->ran);
        self::assertCount(1, $this->test->queue->jobs);
    }

    public function testABrokenJobIsTriedOnceThenAgainAfterItsWaitAndTheRestAreDone(): void
    {
        $this->push('a', 'b', 'c');
        $this->handler->outcomes['b'] = new \RuntimeException('B is broken.');

        $run = $this->test->runner->work([], 10, 'test');

        self::assertSame([2, 1, 0], [$run->done, $run->retried, $run->failed]);
        self::assertSame(['a', 'b', 'c'], $this->handler->ran, 'one run for each attempt');
        $left = array_values($this->test->queue->jobs);
        self::assertSame(['b', 'B is broken.'], [$left[0]['key'], $left[0]['error']]);
        self::assertEquals($this->test->clock->now()->modify('+10 seconds'), $left[0]['at']);
        self::assertSame(['error'], array_column($this->test->logger->records, 'level'));
    }

    public function testAJobThatKeepsFailingIsGivenUpForTheShopToRetry(): void
    {
        $this->push('a');
        $this->handler->outcomes['a'] = JobOutcome::retry('Timeout sending to ada.lovelace+shop@example.co.uk');

        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->test->runner->work([], 10, 'test');
            $this->test->clock->sleep(60);
        }

        self::assertSame([], $this->test->queue->jobs);
        $failed = $this->test->jobs->failed('test.record');
        self::assertSame([['a', 'Timeout sending to [email]', 3, 'Record a']], array_map(static fn($job): array => [$job->uniqueKey, $job->error, $job->attempts, $job->about], $failed));

        unset($this->handler->outcomes['a']);
        self::assertSame(1, $this->test->jobs->retryFailed(null));
        $this->test->runAll();
        self::assertSame([], $this->test->queue->jobs);
        self::assertSame(0, $this->test->queue->failed->count());
    }

    public function testAFailureIsForgottenOnceTheSameWorkIsDone(): void
    {
        $this->push('a');
        $this->handler->outcomes['a'] = JobOutcome::fail('Broken');
        $this->test->runner->work([], 10, 'test');
        self::assertSame(1, $this->test->queue->failed->count());

        // Pushed again (the order changed, or a rebuild), and done this time: nothing is waiting any more.
        unset($this->handler->outcomes['a']);
        $this->push('a');
        $this->test->runAll();
        self::assertSame(0, $this->test->queue->failed->count());
    }

    public function testAJobWhoseWorkerDiedEachTimeIsGivenUp(): void
    {
        $this->push('a');
        $later = $this->test->clock->now()->modify('+1 hour');
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            // Claimed, then never finished: the lock runs out.
            $this->test->queue->claim([], 'dead', $this->test->clock->now(), static fn(string $type): StartedJob => new StartedJob($type, 300));
            $this->test->clock->sleep(301);
        }
        self::assertLessThan($later, $this->test->clock->now());

        $run = $this->test->runner->work([], 10, 'test');

        self::assertSame(1, $run->failed);
        self::assertSame([], $this->handler->ran, 'not run a fourth time');
        self::assertStringContainsString('worker stopped', $this->test->queue->failed->list(null, 1)[0]->error);
    }

    public function testAJobPushedAgainWhileRunningRunsAgain(): void
    {
        $this->push('a');
        $this->handler->outcomes['a'] = JobOutcome::done();
        $claimed = $this->test->queue->claim([], 'one', $this->test->clock->now(), static fn(string $type): StartedJob => new StartedJob($type, 300))[0];
        $this->push('a');
        $this->test->queue->complete($claimed);

        self::assertCount(1, $this->test->queue->jobs);
        $this->test->runAll();
        self::assertSame([], $this->test->queue->jobs);
    }

    public function testARescheduledJobWaitsUntilItsTime(): void
    {
        $this->push('a');
        $this->handler->outcomes['a'] = JobOutcome::reschedule($this->test->clock->now()->modify('+1 day'));

        $this->test->runAll();

        $waiting = $this->test->jobs->waiting('test.record');
        self::assertSame([0, 1], [$waiting->due, $waiting->later]);
    }

    public function testAJobOfAnUnknownTypeFails(): void
    {
        $this->test->queue->push([new \OrillaCart\Jobs\Application\Dto\NewJob('test', 'test.gone', [], null, $this->test->clock->now())], $this->test->clock->now());

        $this->test->runAll();

        self::assertStringContainsString('No handler', $this->test->queue->failed->list(null, 1)[0]->error);
    }

    public function testARequestRunsItsJobsAfterTheResponseUnlessAWorkerServesTheirLane(): void
    {
        $this->push('a');
        $this->test->endRequest();
        self::assertSame(['a'], $this->handler->ran);

        $this->test->workers->heartbeat('worker', ['test'], $this->test->clock->now(), null, 0, 0);
        $this->push('b');
        $this->test->endRequest();
        self::assertSame(['a'], $this->handler->ran, 'the worker takes it');

        $this->test->workers->heartbeat('worker', ['mail'], $this->test->clock->now(), null, 0, 0);
        $this->test->endRequest();
        $this->push('c');
        $this->test->endRequest();
        self::assertSame(['a', 'b', 'c'], $this->handler->ran, 'the worker serves another lane');
    }

    public function testARequestWorksOnlyTheLanesItPushedTo(): void
    {
        $this->test->queue->push([new NewJob('imports', RecordingHandler::type(), ['key' => 'import'], 'import', $this->test->clock->now())], $this->test->clock->now());
        $this->push('a');
        $this->test->endRequest();

        self::assertSame(['a'], $this->handler->ran, 'the import waits for cron or a worker');
        self::assertCount(1, $this->test->queue->jobs);
    }

    public function testARequestThatPushedToManyLanesRunsNoMoreInAllThanOneThatPushedToOne(): void
    {
        $mail = new class implements JobHandler {
            public int $ran = 0;

            public static function type(): string
            {
                return 'test.mail';
            }

            public static function queue(): string
            {
                return 'mail';
            }

            public function maxAttempts(): int
            {
                return 3;
            }

            public function retryAfter(int $attempt): int
            {
                return 10;
            }

            public function lockSeconds(): int
            {
                return 60;
            }

            public function handle(QueuedJob $job): ?JobOutcome
            {
                ++$this->ran;

                return null;
            }

            public function describe(array $payload, ?string $uniqueKey): string
            {
                return 'Mail';
            }
        };
        $this->test->with($mail);
        $this->push(...array_map(static fn(int $i): string => "job-{$i}", range(1, 15)));
        foreach (range(1, 15) as $i) {
            $this->test->jobs->push($mail::type(), [], "mail-{$i}");
        }

        self::assertCount(1, $this->test->deferred, 'one piece of work for both lanes');
        $this->test->endRequest();

        self::assertSame(20, \count($this->handler->ran) + $mail->ran, 'twenty in all, not twenty a lane');
        self::assertCount(10, $this->test->queue->jobs, 'the rest wait for cron or a worker');
    }

    public function testASiteANetworkWorkerLeavesOutSaysSoWhileTheWorkerRuns(): void
    {
        self::assertNull($this->test->workers->leftOutBy());
        $this->test->workers->leftOut('host:42', 'theme');

        $left = $this->test->workers->leftOutBy();
        self::assertNotNull($left);
        self::assertSame(['host:42', 'theme'], [$left->worker, $left->reason]);
        $this->test->clock->sleep(JobWorkers::LEFT_OUT_SECONDS + 1);
        self::assertNull($this->test->workers->leftOutBy(), 'a worker silent since stopped, or serves it now');
    }

    /** PLAN 1566: a worker on a job longer than two minutes looked stopped; and while it is on it, its lane is cron's too. */
    public function testAWorkerLongOnOneJobStillRunsAndLeavesItsLaneToOthers(): void
    {
        $this->test->workers->heartbeat('worker', ['test'], $this->test->clock->now(), new StartedJob('test.record', 1800), 0, 0);
        self::assertSame([], $this->test->workers->unserved(['test']));

        $this->test->clock->sleep(JobWorkers::ALIVE_SECONDS + 1);
        self::assertSame(['worker'], array_column($this->test->workers->workers(), 'name'));
        self::assertSame(['test'], $this->test->workers->unserved(['test']));

        $this->test->clock->sleep(1800);
        self::assertSame([], $this->test->workers->workers());
    }

    public function testWorkersRestartWhenAskedAfterTheyStarted(): void
    {
        $started = $this->test->clock->now();
        self::assertFalse($this->test->workers->shouldRestart($started));
        $this->test->workers->restart();
        self::assertTrue($this->test->workers->shouldRestart($started));
        $this->test->clock->sleep(1);
        self::assertFalse($this->test->workers->shouldRestart($this->test->clock->now()), 'a worker started since');
    }

    private function pushTogether(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->test->jobs->push(BatchingHandler::type(), [], $key);
        }
    }

    private function push(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->test->jobs->push(RecordingHandler::type(), ['key' => $key], $key);
        }
    }
}

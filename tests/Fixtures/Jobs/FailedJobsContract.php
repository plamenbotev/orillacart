<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the jobs given up does, MySQL's and the tests' alike (PLAN 1160): the latest to fail first,
 * of a type or of all, in pages; a retry puts them back due now with fresh attempts, a unique one into the same job
 * pending again; the old pruned but for the types kept; and those of a type forgotten by what they were given.
 *
 * Only the test's own jobs are named: the real side's table is the site's ("every failed job" is not tried here).
 */
abstract class FailedJobsContract extends TestCase
{
    protected const string TYPE = 'test.failed';
    protected const string OTHER = 'test.failed.other';

    abstract protected function failedJobs(): FailedJobs;

    abstract protected function queue(): JobQueue;

    public function testTheLatestToFailFirstOfATypeInPages(): void
    {
        $failed = $this->failedJobs();
        $this->fails(self::TYPE, 'b', [], '1990-01-02 10:00:00');
        $this->fails(self::OTHER, 'c', [], '1990-01-03 10:00:00');
        $this->fails(self::TYPE, 'a', [], '1990-01-01 10:00:00');
        $this->fails(self::TYPE, 'd', [], '1990-01-02 10:00:00');

        self::assertSame(['d', 'b', 'a'], self::keys($failed->list(self::TYPE, 10)), 'by when they failed, the later failed first among those of one moment');
        self::assertSame(['b'], self::keys($failed->list(self::TYPE, 1, 1)), 'a page');
        self::assertSame([3, 1], [$failed->count(self::TYPE), $failed->count(self::OTHER)]);
        $view = $failed->list(self::TYPE, 1)[0];
        self::assertSame(['test', 'Gave up', 1, '1990-01-02T10:00:00+00:00'], [$view->queue, $view->error, $view->attempts, $view->failedAt]);
    }

    public function testARetryPutsThemBackWithFreshAttemptsAUniqueOneIntoItsPendingJob(): void
    {
        $failed = $this->failedJobs();
        $queue = $this->queue();
        $this->fails(self::TYPE, 'again', ['order' => 1], '1990-01-01 10:00:00');
        $this->fails(self::TYPE, 'kept', [], '1990-01-01 10:00:00');
        $queue->push([new NewJob('test', self::TYPE, ['order' => 2], 'again', new \DateTimeImmutable('2030-01-01 12:00:00'))], new \DateTimeImmutable('2030-01-01 12:00:00'));
        $again = array_values(array_filter($failed->list(self::TYPE, 10), static fn(FailedJobView $job): bool => $job->uniqueKey === 'again'));

        self::assertSame(0, $failed->retry([], new \DateTimeImmutable('2030-01-01 12:00:00')), 'none named, none retried');
        self::assertSame(1, $failed->retry([$again[0]->id], new \DateTimeImmutable('2030-01-01 11:00:00')));
        self::assertSame(['kept'], self::keys($failed->list(self::TYPE, 10)), 'no longer failed');
        self::assertSame(1, $queue->pending(self::TYPE), 'merged into the job pending again');
        $claimed = $queue->claim(['test'], 'one', new \DateTimeImmutable('2030-01-01 11:00:00'), static fn(string $type): StartedJob => new StartedJob($type, 300));
        self::assertSame([['again', 1]], array_map(static fn(QueuedJob $job): array => [$job->uniqueKey, $job->attempts], $claimed), 'due now, with fresh attempts');
        $queue->complete($claimed[0]);
    }

    /** PLAN 1557: as a push does, a retry leaves the attempts of a run going on, which count if its worker dies. */
    public function testARetryIntoAJobThatRunsLeavesThatRunItsAttempts(): void
    {
        $queue = $this->queue();
        $this->fails(self::TYPE, 'again', [], '1990-01-01 10:00:00');
        $now = new \DateTimeImmutable('2030-01-01 12:00:00');
        $queue->push([new NewJob('test', self::TYPE, [], 'again', $now)], $now);
        $queue->claim(['test'], 'one', $now, static fn(string $type): StartedJob => new StartedJob($type, 300));

        self::assertSame(1, $this->failedJobs()->retry([$this->failedJobs()->list(self::TYPE, 1)[0]->id], $now));
        $taken = $queue->claim(['test'], 'two', $now->modify('+5 minutes'), static fn(string $type): StartedJob => new StartedJob($type, 300));
        self::assertSame([2], array_map(static fn(QueuedJob $job): int => $job->attempts, $taken));
        $queue->complete($taken[0]);
    }

    public function testTheOldArePrunedButForTheTypesKept(): void
    {
        $failed = $this->failedJobs();
        $this->fails(self::TYPE, 'old', [], '1990-01-01 10:00:00');
        $this->fails(self::TYPE, 'new', [], '1990-01-03 10:00:00');
        $this->fails(self::OTHER, 'kept', [], '1990-01-01 10:00:00');

        $failed->prune(new \DateTimeImmutable('1990-01-02 12:00:00', new \DateTimeZone('Europe/Sofia')), [self::OTHER]);
        self::assertSame(['new'], self::keys($failed->list(self::TYPE, 10)));
        self::assertSame(['kept'], self::keys($failed->list(self::OTHER, 10)), 'a type kept');

        $failed->prune(new \DateTimeImmutable('1990-01-03 10:00:00', new \DateTimeZone('UTC')));
        self::assertSame(['new'], self::keys($failed->list(self::TYPE, 10)), 'one that failed at that moment is not older');
        self::assertSame([], self::keys($failed->list(self::OTHER, 10)));
    }

    public function testThoseOfATypeWithSuchAPayloadAreForgotten(): void
    {
        $failed = $this->failedJobs();
        $this->fails(self::TYPE, 'theirs', ['email' => 'zoë@müller.example', 'path' => 'a/b'], '1990-01-01 10:00:00');
        $this->fails(self::TYPE, 'longer', ['email' => 'joann@example.com'], '1990-01-01 10:00:00');
        $this->fails(self::TYPE, 'other', ['email' => 'bob@example.com'], '1990-01-01 10:00:00');
        $this->fails(self::OTHER, 'another type', ['email' => 'zoë@müller.example'], '1990-01-01 10:00:00');

        self::assertSame(1, $failed->forgetWhere(self::TYPE, static fn(array $payload): bool => $payload === ['email' => 'zoë@müller.example', 'path' => 'a/b']));
        self::assertSame(['other', 'longer'], self::keys($failed->list(self::TYPE, 10)));
        self::assertSame(1, $failed->count(self::OTHER));
        self::assertSame(1, $failed->forget([$failed->list(self::TYPE, 10)[0]->id]));
        self::assertSame(0, $failed->forget([]), 'none named, none forgotten');
        self::assertSame(['longer'], self::keys($failed->list(self::TYPE, 10)));
    }

    /**
     * A job of the type given up at that moment (UTC), after one attempt.
     *
     * @param array<string, mixed> $payload
     */
    private function fails(string $type, string $key, array $payload, string $at, string $error = 'Gave up'): void
    {
        $queue = $this->queue();
        $moment = new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
        $queue->push([new NewJob('test', $type, $payload, $key, $moment)], $moment);
        $claimed = array_values(array_filter($queue->claim(['test'], 'contract', $moment, static fn(string $type): StartedJob => new StartedJob($type, 300, 100)), static fn(QueuedJob $job): bool => $job->uniqueKey === $key));
        self::assertCount(1, $claimed, 'pushed and taken');
        $queue->fail($claimed[0], $error, $moment);
    }

    /**
     * @param list<FailedJobView> $jobs
     *
     * @return list<string|null>
     */
    private static function keys(array $jobs): array
    {
        return array_map(static fn(FailedJobView $job): ?string => $job->uniqueKey, $jobs);
    }
}

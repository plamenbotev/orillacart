<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Domain\JobKey;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalFailedJobs;
use OrillaCart\Jobs\Infrastructure\Doctrine\DbalJobQueue;
use OrillaCart\Jobs\Infrastructure\Doctrine\JobTables;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tests\Fixtures\Jobs\JobQueueContract;

/** The queue in MySQL, to the same contract as the tests' (MemoryJobQueueTest). */
final class DbalJobQueueTest extends JobQueueContract
{
    private JobTables $tables;
    private Transactions $transactions;

    protected function setUp(): void
    {
        parent::setUp();
        $entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), SiteContext::now())->create();
        $this->tables = new JobTables($entities);
        $this->transactions = new DoctrineTransactions($entities, new AfterCommit());
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    protected function queue(): JobQueue
    {
        return new DbalJobQueue($this->tables, $this->transactions);
    }

    protected function failed(): FailedJobs
    {
        return new DbalFailedJobs($this->tables, $this->transactions);
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run(static fn(): mixed => $work());
    }

    /**
     * PLAN 1555: between finding the jobs to forget and deleting them, one was pushed again about somebody else; it was
     * deleted too. The transaction here pushes just before the deletion starts.
     */
    public function testAJobPushedForSomebodyElseWhileItsOldPayloadIsForgottenIsKept(): void
    {
        $queue = $this->queue();
        $job = fn(string $key, string $email): NewJob => new NewJob('test', 'test.job', ['email' => $email], $key, $this->now);
        $queue->push([$job('1', 'ada@example.com'), $job('2', 'ada@example.com')], $this->now);
        $meanwhile = new class ($this->transactions, fn() => $queue->push([$job('1', 'bob@example.com'), $job('2', 'ada@example.com')], $this->now)) implements Transactions {
            public function __construct(private readonly Transactions $transactions, private readonly \Closure $before) {}

            public function run(\Closure $work): mixed
            {
                ($this->before)();

                return $this->transactions->run($work);
            }

            public function isOpen(): bool
            {
                return $this->transactions->isOpen();
            }

            public function afterwards(\Closure $work): void
            {
                $this->transactions->afterwards($work);
            }

            public function last(string $what, mixed $one, \Closure $write): void
            {
                $this->transactions->last($what, $one, $write);
            }

            public function gathered(string $what): array
            {
                return $this->transactions->gathered($what);
            }
        };

        self::assertSame(1, new DbalJobQueue($this->tables, $meanwhile)->forgetWith('test.job', ['email' => 'ada@example.com']), 'pushed again about the same person: forgotten all the same');
        $left = $queue->claim(['test'], 'one', $this->now, static fn(string $type): StartedJob => new StartedJob($type, 300, 10));
        self::assertSame([['email' => 'bob@example.com']], array_map(static fn(QueuedJob $one): array => $one->payload, $left));
    }

    /**
     * PLAN 1559: a job pushed early in a transaction (a checkout) kept its row locked until the end, so another request
     * that pushed it waited, and two that pushed the same jobs in another order ended in a deadlock.
     */
    public function testAJobPushedInATransactionKeepsNoOtherRequestWaitingUntilItsEnd(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $queue = $this->queue();
        $job = fn(string $payload): NewJob => new NewJob('test', 'test.job', ['by' => $payload], '1', $this->now);
        $queue->push([$job('before')], $this->now);
        $other = self::other();

        $this->inTransaction(static function () use ($queue, $job, $other, $wpdb): void {
            $queue->push([$job('ours')], new \DateTimeImmutable('2030-01-01 12:00:00'));
            self::assertSame(1, $other->query((string) $other->prepare('UPDATE %i SET version = version + 1 WHERE type = %s AND unique_key = %s', $wpdb->prefix . 'orillacart_jobs', 'test.job', '1')), $other->last_error);
        });

        $left = $queue->claim(['test'], 'one', $this->now, static fn(string $type): StartedJob => new StartedJob($type, 300));
        self::assertSame([['by' => 'ours']], array_map(static fn(QueuedJob $one): array => $one->payload, $left));
    }

    /**
     * PLAN 1570: a push that found its job by a unique index kept the gap next to it too, where another request's job
     * would go, and two orders that each pushed the other's neighbour ended in a deadlock.
     */
    public function testAPushKeepsNoOtherJobFromBeingAdded(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $queue = $this->queue();
        $jobs = fn(string $start): array => array_map(fn(int $key): NewJob => new NewJob('test', 'test.job', [], "{$start}{$key}", $this->now), range(1, 9));
        $queue->push($jobs(''), $this->now);
        $other = self::other();

        $this->inTransaction(static function () use ($queue, $jobs, $other, $wpdb): void {
            $queue->push($jobs(''), new \DateTimeImmutable('2030-01-01 12:00:00'));
            self::assertSame(9, $queue->pending('test.job'), 'written');
            foreach ($jobs('1') as $job) {
                self::assertSame(1, $other->query((string) $other->prepare("INSERT INTO %i (id, queue, type, unique_key, payload, available_at, created_at, version, attempts, place) VALUES (%s, 'test', 'test.job', %s, '{}', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 1, 0, 1)", $wpdb->prefix . 'orillacart_jobs', JobKey::id('test.job', $job->uniqueKey), (string) $job->uniqueKey)), $other->last_error);
            }
        });
    }

    /** Another request's connection, which waits a second for a lock. */
    private static function other(): \wpdb
    {
        $setting = static fn(string $name): string => \is_string($value = \constant($name)) ? $value : '';
        $other = new \wpdb($setting('DB_USER'), $setting('DB_PASSWORD'), $setting('DB_NAME'), $setting('DB_HOST'));
        $other->suppress_errors();
        $other->query('SET SESSION innodb_lock_wait_timeout = 1');

        return $other;
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        foreach (['jobs', 'failed_jobs'] as $table) {
            $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE type IN (%s, %s)', $wpdb->prefix . 'orillacart_' . $table, 'test.job', 'test.none'));
        }
    }
}

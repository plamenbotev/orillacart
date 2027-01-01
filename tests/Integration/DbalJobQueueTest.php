<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobQueue;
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
        };

        self::assertSame(1, new DbalJobQueue($this->tables, $meanwhile)->forgetWith('test.job', ['email' => 'ada@example.com']), 'pushed again about the same person: forgotten all the same');
        $left = $queue->claim(['test'], 10, 'one', $this->now, $this->lockedUntil);
        self::assertSame([['email' => 'bob@example.com']], array_map(static fn(QueuedJob $one): array => $one->payload, $left));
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

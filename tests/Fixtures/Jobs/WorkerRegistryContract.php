<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\Heartbeat;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Application\Dto\WorkerView;
use OrillaCart\Jobs\Application\WorkerRegistry;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of what the workers tell the shop does, the site's and the tests' alike (PLAN 1160): a worker's
 * last beat, by name, its moments in UTC to the second and its name and lanes cut to what is kept; those seen since
 * a moment, by name; the long silent pruned; and the restart asked for, WP-Cron's last run and the last worker to
 * leave the site out, each to the second.
 */
abstract class WorkerRegistryContract extends TestCase
{
    /** The names of the test's own workers. */
    protected const string WORKER = 'contract-1160-';

    abstract protected function registry(): WorkerRegistry;

    public function testTheLastBeatOfEachWorkerSeenSinceByName(): void
    {
        $registry = $this->registry();
        $sofia = new \DateTimeZone('Europe/Sofia');
        $registry->heartbeat(new Heartbeat(self::WORKER . 'b', ['default'], new \DateTimeImmutable('2030-01-01 11:00:00', $sofia), new \DateTimeImmutable('2030-01-01 12:00:00.750', $sofia), null, 3, 1024));
        $registry->heartbeat(new Heartbeat(self::WORKER . 'a', ['mail', 'default'], new \DateTimeImmutable('2030-01-01 09:00:00'), new \DateTimeImmutable('2030-01-01 09:30:00'), new StartedJob('mail.send', 3600), 0, 2048));
        $registry->heartbeat(new Heartbeat(self::WORKER . 'b', ['default'], new \DateTimeImmutable('2030-01-01 11:00:00', $sofia), new \DateTimeImmutable('2030-01-01 12:05:00', $sofia), new StartedJob('order.paid', 60), 4, 4096));
        $registry->heartbeat(new Heartbeat(self::WORKER . 'old', [], new \DateTimeImmutable('2030-01-01 07:00:00'), new \DateTimeImmutable('2030-01-01 08:00:00'), null, 0, 0));

        self::assertSame([
            [self::WORKER . 'a', ['mail', 'default'], '2030-01-01T09:00:00+00:00', '2030-01-01T09:30:00+00:00', 'mail.send', 0, 2048],
            [self::WORKER . 'b', ['default'], '2030-01-01T09:00:00+00:00', '2030-01-01T10:05:00+00:00', 'order.paid', 4, 4096],
        ], $this->own($registry->workers(new \DateTimeImmutable('2030-01-01 09:30:00'))), 'by name, in UTC, the last beat of each');

        $running = static fn(string $now): array => array_column($registry->workers(new \DateTimeImmutable('2030-01-01 10:00:00'), new \DateTimeImmutable($now)), 'name');
        self::assertContains(self::WORKER . 'a', $running('2030-01-01 10:29:59'), 'not seen since, but its job may take an hour (PLAN 1566)');
        self::assertNotContains(self::WORKER . 'a', $running('2030-01-01 10:30:00'), 'and no longer');

        $registry->prune(new \DateTimeImmutable('2030-01-01 09:30:00'));
        self::assertSame([self::WORKER . 'a', self::WORKER . 'b'], array_column($this->own($registry->workers(new \DateTimeImmutable('2000-01-01'))), 0), 'one seen at that moment stays');
        $registry->forget(self::WORKER . 'a');
        self::assertSame([self::WORKER . 'b'], array_column($this->own($registry->workers(new \DateTimeImmutable('2000-01-01'))), 0));
    }

    public function testANameAndLanesAreCutToWhatIsKept(): void
    {
        $registry = $this->registry();
        $name = self::WORKER . str_repeat('é', 100);
        $lanes = array_map(static fn(int $n): string => 'lane' . $n, range(1, 60));
        $registry->heartbeat(new Heartbeat($name, $lanes, new \DateTimeImmutable('2030-01-01 09:00:00'), new \DateTimeImmutable('2030-01-01 09:30:00'), null, 0, 0));

        $seen = $this->own($registry->workers(new \DateTimeImmutable('2030-01-01 09:00:00')));
        self::assertSame([mb_substr($name, 0, 100)], array_column($seen, 0), 'its first 100 letters');
        self::assertSame(explode(',', mb_substr(implode(',', $lanes), 0, 255)), $seen[0][1], 'the lanes, to 255 letters');
    }

    public function testTheRestartCronAndLeftOutAreKeptToTheSecond(): void
    {
        $registry = $this->registry();
        self::assertNull($registry->restartRequestedAt());
        self::assertNull($registry->cronRanAt());
        self::assertNull($registry->leftOutBy());

        $registry->requestRestart(new \DateTimeImmutable('2030-01-01 12:00:00.900', new \DateTimeZone('Europe/Sofia')));
        $registry->cronRan(new \DateTimeImmutable('2030-01-01 10:00:00.400'));
        $registry->leftOut('net-worker', 'Plugins the worker did not load: shop-extra.', new \DateTimeImmutable('2030-01-01 11:00:00.200', new \DateTimeZone('America/New_York')));

        self::assertSame('2030-01-01T10:00:00.000000+00:00', $registry->restartRequestedAt()?->format('Y-m-d\TH:i:s.uP'), 'in UTC, to the second');
        self::assertSame('2030-01-01T10:00:00.000000+00:00', $registry->cronRanAt()?->format('Y-m-d\TH:i:s.uP'));
        $left = $registry->leftOutBy() ?? self::fail('kept');
        self::assertSame(['net-worker', 'Plugins the worker did not load: shop-extra.', '2030-01-01T16:00:00.000000+00:00'], [$left['worker'], $left['reason'], $left['at']->format('Y-m-d\TH:i:s.uP')]);
    }

    /**
     * @param list<WorkerView> $workers
     *
     * @return list<array{string, list<string>, string, string, ?string, int, int}> the test's own
     */
    private function own(array $workers): array
    {
        return array_values(array_map(
            static fn(WorkerView $worker): array => [$worker->name, $worker->queues, $worker->startedAt, $worker->seenAt, $worker->working, $worker->jobsDone, $worker->memory],
            array_filter($workers, static fn(WorkerView $worker): bool => str_starts_with($worker->name, self::WORKER)),
        ));
    }
}

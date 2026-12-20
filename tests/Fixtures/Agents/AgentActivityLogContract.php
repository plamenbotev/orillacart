<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\AgentActivityLog;
use OrillaCart\Agents\Domain\AgentActivityDay;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the counts of what agents did does, MySQL's and the tests' alike (PLAN 1160): each count one
 * more on its day for its platform, the platforms' sums from a day on with the last day each did any, the busiest
 * first, the days before a day forgotten, and every count in one of the shop's transactions.
 */
abstract class AgentActivityLogContract extends TestCase
{
    /** Platforms no agent comes from. */
    protected const string PLATFORM = 'contract-1160-';

    abstract protected function activity(): AgentActivityLog;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testEachPlatformsSumsFromADayOnTheBusiestFirst(): void
    {
        $this->counted('beta.example', AgentActivityDay::STARTED, '1990-01-01', '1990-01-02', '1990-01-02');
        $this->counted('beta.example', AgentActivityDay::HANDED, '1990-01-02');
        $this->counted('beta.example', AgentActivityDay::COMPLETED, '1990-01-03');
        $this->counted('alpha.example', AgentActivityDay::STARTED, '1990-01-02', '1990-01-04');
        $this->counted('gamma.example', AgentActivityDay::STARTED, '1990-01-02', '1990-01-02');
        $this->counted('old.example', AgentActivityDay::STARTED, '1989-12-31');

        self::assertSame([
            ['platform' => self::PLATFORM . 'alpha.example', 'started' => 2, 'handed' => 0, 'completed' => 0, 'last' => '1990-01-04'],
            ['platform' => self::PLATFORM . 'beta.example', 'started' => 2, 'handed' => 1, 'completed' => 1, 'last' => '1990-01-03'],
            ['platform' => self::PLATFORM . 'gamma.example', 'started' => 2, 'handed' => 0, 'completed' => 0, 'last' => '1990-01-02'],
        ], $this->own($this->activity()->since(new \DateTimeImmutable('1990-01-02'))), 'from the day on; the most started first, then by name');
    }

    public function testTheDaysBeforeADayAreForgotten(): void
    {
        $this->counted('beta.example', AgentActivityDay::STARTED, '1990-01-01', '1990-01-02');
        $activity = $this->activity();

        $this->inTransaction(static fn() => $activity->forgetBefore(new \DateTimeImmutable('1990-01-02')));

        self::assertSame([['platform' => self::PLATFORM . 'beta.example', 'started' => 1, 'handed' => 0, 'completed' => 0, 'last' => '1990-01-02']], $this->own($activity->since(new \DateTimeImmutable('1980-01-01'))), 'the day itself is kept');
    }

    /** A count and a forgetting change the log in one of the shop's transactions only, as the real one writes. */
    public function testAWriteNeedsATransaction(): void
    {
        $activity = $this->activity();
        $this->counted('kept.example', AgentActivityDay::STARTED, '1990-01-01');
        $refused = 0;
        foreach ([static fn() => $activity->count(self::PLATFORM . 'kept.example', AgentActivityDay::STARTED, new \DateTimeImmutable('1990-01-01')), static fn() => $activity->forgetBefore(new \DateTimeImmutable('1991-01-01'))] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused, 'every write outside a transaction is refused');
        self::assertSame([1], array_column($this->own($activity->since(new \DateTimeImmutable('1980-01-01'))), 'started'), 'not counted again, nothing forgotten');
    }

    /** @param AgentActivityDay::STARTED|AgentActivityDay::HANDED|AgentActivityDay::COMPLETED $what */
    private function counted(string $platform, string $what, string ...$days): void
    {
        $activity = $this->activity();
        foreach ($days as $day) {
            $this->inTransaction(static fn() => $activity->count(self::PLATFORM . $platform, $what, new \DateTimeImmutable($day)));
        }
    }

    /**
     * @param list<array{platform: string, started: int, handed: int, completed: int, last: string}> $rows
     *
     * @return list<array{platform: string, started: int, handed: int, completed: int, last: string}> the test's own
     */
    private function own(array $rows): array
    {
        return array_values(array_filter($rows, static fn(array $row): bool => str_starts_with($row['platform'], self::PLATFORM)));
    }
}

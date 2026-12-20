<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\AgentActivityLog;
use OrillaCart\Agents\Domain\AgentActivityDay;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * The agents' activity log in memory, as MySQL keeps it (PLAN 1160): a row a day and platform (names compared as
 * its _ci collation compares them), summed from a day on, the busiest first; given the shop's transactions, a write
 * outside one refused. It also lists what it was told, "platform what", in order.
 */
final class CountingAgentActivityLog implements AgentActivityLog
{
    use WrittenInTransactions;

    /** @var list<string> */
    public array $counted = [];
    /** @var list<array{day: string, platform: string, counts: array<string, int>}> a row a day and platform */
    private array $days = [];

    public function count(string $platform, string $what, \DateTimeImmutable $day): void
    {
        $this->written('An agent activity count');
        $this->counted[] = $platform . ' ' . $what;
        $platform = mb_substr($platform, 0, 100);
        foreach ($this->days as $i => $row) {
            if ($row['day'] === $day->format('Y-m-d') && MappedKeys::same($row['platform'], $platform)) {
                $this->days[$i]['counts'][$what] = ($row['counts'][$what] ?? 0) + 1;

                return;
            }
        }
        $this->days[] = ['day' => $day->format('Y-m-d'), 'platform' => $platform, 'counts' => [$what => 1]];
    }

    public function since(\DateTimeImmutable $day): array
    {
        /** @var list<array{platform: string, started: int, handed: int, completed: int, last: string}> $sums */
        $sums = [];
        foreach ($this->days as $row) {
            if ($row['day'] < $day->format('Y-m-d')) {
                continue;
            }
            $at = null;
            foreach ($sums as $i => $sum) {
                if (MappedKeys::same($sum['platform'], $row['platform'])) {
                    $at = $i;
                }
            }
            $sum = $at === null ? ['platform' => $row['platform'], 'started' => 0, 'handed' => 0, 'completed' => 0, 'last' => $row['day']] : $sums[$at];
            $sum = [
                'platform' => $sum['platform'],
                'started' => $sum['started'] + ($row['counts'][AgentActivityDay::STARTED] ?? 0),
                'handed' => $sum['handed'] + ($row['counts'][AgentActivityDay::HANDED] ?? 0),
                'completed' => $sum['completed'] + ($row['counts'][AgentActivityDay::COMPLETED] ?? 0),
                'last' => max($sum['last'], $row['day']),
            ];
            if ($at === null) {
                $sums[] = $sum;
            } else {
                $sums[$at] = $sum;
            }
        }
        usort($sums, static fn(array $a, array $b): int => [$b['started'], MappedKeys::order($a['platform'], $b['platform'])] <=> [$a['started'], 0]);

        return \array_slice($sums, 0, 50);
    }

    public function forgetBefore(\DateTimeImmutable $day): void
    {
        $this->written('An agent activity count');
        $this->days = array_values(array_filter($this->days, static fn(array $row): bool => $row['day'] >= $day->format('Y-m-d')));
    }
}

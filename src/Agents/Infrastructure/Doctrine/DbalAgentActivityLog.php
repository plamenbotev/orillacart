<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Agents\Application\AgentActivityLog;
use OrillaCart\Agents\Domain\AgentActivityDay;

/** The counts in their table, each added by one statement the database runs whole. */
final readonly class DbalAgentActivityLog implements AgentActivityLog
{
    private const array COLUMNS = [AgentActivityDay::STARTED => 'started', AgentActivityDay::HANDED => 'handed', AgentActivityDay::COMPLETED => 'completed'];

    public function __construct(private EntityManagerInterface $entityManager) {}

    public function count(string $platform, string $what, \DateTimeImmutable $day): void
    {
        $column = self::COLUMNS[$what];
        $this->entityManager->getConnection()->executeStatement(
            "INSERT INTO {$this->table()} (day, platform, {$column}) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE {$column} = {$column} + 1",
            [$day->format('Y-m-d'), mb_substr($platform, 0, 100)],
        );
    }

    public function since(\DateTimeImmutable $day): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT platform, SUM(started) AS started, SUM(handed) AS handed, SUM(completed) AS completed, MAX(day) AS last_day FROM {$this->table()} WHERE day >= ? GROUP BY platform ORDER BY started DESC, platform LIMIT 50",
            [$day->format('Y-m-d')],
        );

        return array_map(static fn(array $row): array => [
            'platform' => \is_string($row['platform']) ? $row['platform'] : '',
            'started' => is_numeric($row['started']) ? (int) $row['started'] : 0,
            'handed' => is_numeric($row['handed']) ? (int) $row['handed'] : 0,
            'completed' => is_numeric($row['completed']) ? (int) $row['completed'] : 0,
            'last' => \is_string($row['last_day']) ? substr($row['last_day'], 0, 10) : '',
        ], $rows);
    }

    public function forgetBefore(\DateTimeImmutable $day): void
    {
        $this->entityManager->getConnection()->executeStatement("DELETE FROM {$this->table()} WHERE day < ?", [$day->format('Y-m-d')]);
    }

    private function table(): string
    {
        return $this->entityManager->getClassMetadata(AgentActivityDay::class)->getTableName();
    }
}

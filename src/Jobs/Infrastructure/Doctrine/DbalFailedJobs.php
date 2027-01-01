<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Failed jobs in the failed_jobs table. A retry moves them back in one transaction; a unique job whose key is
 * already pending again is merged into that one. Every change runs in the shop's transaction (PLAN 1159): the
 * work's own when one is open, else one of its own.
 */
final readonly class DbalFailedJobs implements FailedJobs
{
    private const int CHUNK = 500;

    public function __construct(private JobTables $tables, private Transactions $transactions) {}

    public function list(?string $type, int $limit, int $offset = 0): array
    {
        [$where, $params] = $type === null ? ['', []] : ['WHERE type = ?', [$type]];
        $rows = $this->tables->connection()->fetchAllAssociative(
            \sprintf('SELECT id, queue, type, unique_key, payload, error, attempts, failed_at FROM %s %s ORDER BY failed_at DESC, id DESC LIMIT %d OFFSET %d', $this->tables->failed(), $where, max(1, $limit), max(0, $offset)),
            $params,
        );

        return array_map(static function (array $row): FailedJobView {
            return new FailedJobView(
                \is_string($row['id']) ? $row['id'] : '',
                \is_string($row['queue']) ? $row['queue'] : '',
                \is_string($row['type']) ? $row['type'] : '',
                \is_string($row['unique_key']) ? $row['unique_key'] : null,
                self::payload($row['payload']),
                \is_string($row['error']) ? $row['error'] : '',
                is_numeric($row['attempts']) ? (int) $row['attempts'] : 0,
                DbalJobQueue::moment($row['failed_at']) ?? '',
            );
        }, $rows);
    }

    public function count(?string $type = null): int
    {
        [$where, $params] = $type === null ? ['', []] : [' WHERE type = ?', [$type]];
        $count = $this->tables->connection()->fetchOne("SELECT COUNT(*) FROM {$this->tables->failed()}{$where}", $params);

        return is_numeric($count) ? (int) $count : 0;
    }

    public function retry(?array $ids, \DateTimeImmutable $now): int
    {
        if ($ids === []) {
            return 0;
        }
        $connection = $this->tables->connection();
        $failed = $this->tables->failed();
        // Read first, then locked by id: a lock on all of them would keep a worker from adding one meanwhile.
        $ids ??= array_values(array_filter($connection->fetchFirstColumn("SELECT id FROM {$failed}"), is_string(...)));
        sort($ids, \SORT_STRING);

        return $this->transactions->run(function () use ($connection, $failed, $ids, $now): int {
            // The failures first, all of them, then the jobs: DbalJobQueue never waits for a failure while it has a job.
            $theirs = [];
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $theirs[] = $connection->fetchFirstColumn("SELECT id FROM {$failed} WHERE id IN (?) ORDER BY id FOR UPDATE", [$chunk], [ArrayParameterType::STRING]);
            }
            foreach (array_filter($theirs) as $chunk) {
                $this->putBack($chunk, UtcDateTimeType::text($now));
                $connection->executeStatement("DELETE FROM {$failed} WHERE id IN (?)", [$chunk], [ArrayParameterType::STRING]);
            }

            return \count(array_merge(...$theirs));
        });
    }

    /** @param list<mixed> $ids */
    private function putBack(array $ids, string $moment): void
    {
        $jobs = $this->tables->jobs();
        $this->tables->connection()->executeStatement(
            "INSERT INTO {$jobs} (id, queue, type, unique_key, payload, available_at, created_at, version, attempts, place)
             SELECT id, queue, type, unique_key, payload, ?, ?, " . JobTables::NEW_VERSION . ", 0, UUID_SHORT() FROM {$this->tables->failed()} WHERE id IN (?) ORDER BY id
             ON DUPLICATE KEY UPDATE version = {$jobs}.version + 1, available_at = LEAST({$jobs}.available_at, VALUES(available_at)), attempts = IF({$jobs}.locked_until > ?, {$jobs}.attempts, 0), last_error = NULL",
            [$moment, $moment, $ids, $moment],
            [2 => ArrayParameterType::STRING],
        );
    }

    public function forget(?array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $failed = $this->tables->failed();

        return $this->transactions->run(fn(): int => (int) ($ids === null
            ? $this->tables->connection()->executeStatement("DELETE FROM {$failed}")
            : $this->tables->connection()->executeStatement("DELETE FROM {$failed} WHERE id IN (?)", [$ids], [ArrayParameterType::STRING])));
    }

    public function forgetWhere(string $type, \Closure $which): int
    {
        $ids = [];
        foreach ($this->tables->connection()->iterateAssociative("SELECT id, payload FROM {$this->tables->failed()} WHERE type = ?", [$type]) as $row) {
            if (\is_string($row['id']) && $which(self::payload($row['payload']))) {
                $ids[] = $row['id'];
            }
        }
        $failed = $this->tables->failed();
        $connection = $this->tables->connection();
        $this->transactions->run(static function () use ($connection, $ids, $failed): void {
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $connection->executeStatement("DELETE FROM {$failed} WHERE id IN (?)", [$chunk], [ArrayParameterType::STRING]);
            }
        });

        return \count($ids);
    }

    /** @return array<string, mixed> */
    private static function payload(mixed $stored): array
    {
        $payload = \is_string($stored) ? json_decode($stored, true) : null;
        $named = [];
        foreach (\is_array($payload) ? $payload : [] as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }

    public function prune(\DateTimeImmutable $before, array $keep = []): void
    {
        $this->transactions->run(fn() => $keep === []
            ? $this->tables->connection()->executeStatement("DELETE FROM {$this->tables->failed()} WHERE failed_at < ?", [UtcDateTimeType::text($before)])
            : $this->tables->connection()->executeStatement(
                "DELETE FROM {$this->tables->failed()} WHERE failed_at < ? AND type NOT IN (?)",
                [UtcDateTimeType::text($before), $keep],
                [ParameterType::STRING, ArrayParameterType::STRING],
            ));
    }
}

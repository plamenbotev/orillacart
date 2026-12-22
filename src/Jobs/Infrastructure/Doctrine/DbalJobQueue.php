<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use OrillaCart\Extension\Privacy\HeldEmail;
use OrillaCart\Jobs\Application\Dto\JobCounts;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\ScheduledJobView;
use OrillaCart\Jobs\Application\Dto\WaitingJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * The queue in the jobs table (MySQL 8.0, MariaDB 10.6). Unique jobs upsert one row per type and key and count
 * up its version; workers claim with FOR UPDATE SKIP LOCKED in a short transaction, so each takes different
 * jobs and none waits for another, and finish a job only at the version they claimed. Every write is a few
 * statements for a whole batch, whatever its size, in the shop's transaction (PLAN 1159): the work's own when one is
 * open, so a job pushed with an order is kept or dropped with it, else one of its own around the queue's change,
 * as a worker's claim, hold and settling are each kept at once whatever the jobs do next.
 */
final readonly class DbalJobQueue implements JobQueue
{
    private const int CHUNK = 500;

    public function __construct(private JobTables $tables, private Transactions $transactions) {}

    public function push(array $jobs, \DateTimeImmutable $now): void
    {
        $this->transactions->run(fn() => $this->pushNow($jobs, $now));
    }

    /** @param list<NewJob> $jobs */
    private function pushNow(array $jobs, \DateTimeImmutable $now): void
    {
        $connection = $this->tables->connection();
        $created = UtcDateTimeType::text($now);
        $unique = [];
        $plain = [];
        foreach ($jobs as $job) {
            $row = [$job->queue, $job->type, $job->uniqueKey, (string) wp_json_encode((object) $job->payload), UtcDateTimeType::text($job->availableAt), $created];
            if ($job->uniqueKey === null) {
                $plain[] = $row;
            } else {
                // Grouped by due time: the upsert keeps the sooner of the pending job's and this one's.
                $unique[$row[4]][] = $row;
            }
        }
        $columns = '(queue, type, unique_key, payload, available_at, created_at, version, attempts)';
        $placeholders = static fn(int $count): string => implode(', ', array_fill(0, $count, '(?, ?, ?, ?, ?, ?, 1, 0)'));
        foreach (array_chunk($plain, self::CHUNK) as $chunk) {
            $connection->executeStatement("INSERT INTO {$this->tables->jobs()} {$columns} VALUES {$placeholders(\count($chunk))}", array_merge(...$chunk));
        }
        foreach ($unique as $at => $rows) {
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                $connection->executeStatement(
                    "INSERT INTO {$this->tables->jobs()} {$columns} VALUES {$placeholders(\count($chunk))}
                     ON DUPLICATE KEY UPDATE version = version + 1, payload = VALUES(payload), available_at = LEAST(available_at, ?), attempts = 0, last_error = NULL",
                    [...array_merge(...$chunk), $at],
                );
            }
        }
    }

    public function add(NewJob $job, \DateTimeImmutable $now): bool
    {
        // INSERT IGNORE: the unique key (type, unique_key) decides, so two adding at once add one.
        return $this->transactions->run(fn(): bool => $this->tables->connection()->executeStatement(
            "INSERT IGNORE INTO {$this->tables->jobs()} (queue, type, unique_key, payload, available_at, created_at, version, attempts) VALUES (?, ?, ?, ?, ?, ?, 1, 0)",
            [$job->queue, $job->type, $job->uniqueKey, (string) wp_json_encode((object) $job->payload), UtcDateTimeType::text($job->availableAt), UtcDateTimeType::text($now)],
        ) > 0);
    }

    public function hold(array $jobs, \DateTimeImmutable $until): void
    {
        if ($jobs === []) {
            return;
        }
        $ids = array_map(static fn(QueuedJob $job): int => (int) $job->id, $jobs);
        $this->transactions->run(fn() => $this->tables->connection()->executeStatement(
            "UPDATE {$this->tables->jobs()} SET locked_until = ? WHERE id IN (" . implode(', ', array_fill(0, \count($ids), '?')) . ')',
            [UtcDateTimeType::text($until), ...$ids],
        ));
    }

    public function claim(array $queues, int $limit, string $worker, \DateTimeImmutable $now, \DateTimeImmutable $lockedUntil): array
    {
        $connection = $this->tables->connection();
        $jobs = $this->tables->jobs();
        $moment = UtcDateTimeType::text($now);

        return $this->transactions->run(static function () use ($connection, $jobs, $queues, $moment, $limit, $worker, $lockedUntil): array {
            $lanes = $queues === [] ? '' : 'queue IN (' . implode(', ', array_fill(0, \count($queues), '?')) . ') AND ';
            $rows = $connection->fetchAllAssociative(
                \sprintf(
                    'SELECT id, queue, type, unique_key, payload, version, attempts FROM %s
                     WHERE %savailable_at <= ? AND (locked_until IS NULL OR locked_until <= ?)
                     ORDER BY available_at, id LIMIT %d FOR UPDATE SKIP LOCKED',
                    $jobs,
                    $lanes,
                    max(1, $limit),
                ),
                [...$queues, $moment, $moment],
            );
            if ($rows === []) {
                return [];
            }
            $ids = array_map(static fn(array $row): int => self::int($row['id']), $rows);
            $connection->executeStatement(
                "UPDATE {$jobs} SET locked_until = ?, locked_by = ?, attempts = attempts + 1 WHERE id IN (" . implode(', ', array_fill(0, \count($ids), '?')) . ')',
                [UtcDateTimeType::text($lockedUntil), mb_substr($worker, 0, 100), ...$ids],
            );

            return array_map(static fn(array $row): QueuedJob => new QueuedJob(
                (string) self::int($row['id']),
                \is_string($row['queue']) ? $row['queue'] : '',
                \is_string($row['type']) ? $row['type'] : '',
                \is_string($row['unique_key']) ? $row['unique_key'] : null,
                self::payload($row['payload']),
                self::int($row['version']),
                self::int($row['attempts']) + 1,
            ), $rows);
        });
    }

    public function complete(array $jobs): void
    {
        if ($jobs !== []) {
            $this->transactions->run(fn() => $this->completeNow($jobs));
        }
    }

    /** @param non-empty-list<QueuedJob> $jobs */
    private function completeNow(array $jobs): void
    {
        $connection = $this->tables->connection();
        foreach (array_chunk($jobs, self::CHUNK) as $chunk) {
            $connection->executeStatement(
                "DELETE FROM {$this->tables->jobs()} WHERE (id, version) IN (" . implode(', ', array_fill(0, \count($chunk), '(?, ?)')) . ')',
                array_merge(...array_map(static fn(QueuedJob $job): array => [(int) $job->id, $job->version], $chunk)),
            );
            // Pushed again while they ran: left for the next run, due as the push made them.
            $this->release(array_map(static fn(QueuedJob $job): int => (int) $job->id, $chunk));
            // The same work failed before: done now, so the shop is no longer told it is waiting.
            $keyed = array_values(array_filter($chunk, static fn(QueuedJob $job): bool => $job->uniqueKey !== null));
            if ($keyed !== []) {
                $connection->executeStatement(
                    "DELETE FROM {$this->tables->failed()} WHERE (type, unique_key) IN (" . implode(', ', array_fill(0, \count($keyed), '(?, ?)')) . ')',
                    array_merge(...array_map(static fn(QueuedJob $job): array => [$job->type, (string) $job->uniqueKey], $keyed)),
                );
            }
        }
    }

    public function reschedule(QueuedJob $job, \DateTimeImmutable $at): void
    {
        $this->transactions->run(function () use ($job, $at): void {
            $changed = $this->tables->connection()->executeStatement(
                "UPDATE {$this->tables->jobs()} SET available_at = ?, attempts = 0, locked_until = NULL, locked_by = NULL, last_error = NULL WHERE id = ? AND version = ?",
                [UtcDateTimeType::text($at), (int) $job->id, $job->version],
            );
            if ($changed === 0) {
                $this->release([(int) $job->id]);
            }
        });
    }

    public function retry(QueuedJob $job, string $error, \DateTimeImmutable $at): void
    {
        $this->transactions->run(function () use ($job, $error, $at): void {
            $changed = $this->tables->connection()->executeStatement(
                "UPDATE {$this->tables->jobs()} SET available_at = ?, last_error = ?, locked_until = NULL, locked_by = NULL WHERE id = ? AND version = ?",
                [UtcDateTimeType::text($at), $error, (int) $job->id, $job->version],
            );
            if ($changed === 0) {
                $this->release([(int) $job->id]);
            }
        });
    }

    public function cancel(string $type, string $uniqueKey, \DateTimeImmutable $now): bool
    {
        return $this->transactions->run(fn(): bool => $this->tables->connection()->executeStatement(
            "DELETE FROM {$this->tables->jobs()} WHERE type = ? AND unique_key = ? AND (locked_until IS NULL OR locked_until <= ?)",
            [$type, $uniqueKey, UtcDateTimeType::text($now)],
        ) > 0);
    }

    public function forgetMentioning(string $type, string $email, ?string $unless = null): int
    {
        if (trim($email) === '') {
            return 0;
        }

        return $this->forgetWhich($type, HeldEmail::where("LOWER(CONCAT(payload, ' ', COALESCE(last_error, '')))", $email), static fn(string $payload, string $error): bool => HeldEmail::in($payload . "\n" . $error, $email) && ($unless === null || !self::has($payload, [$unless => true])));
    }

    public function forgetWith(string $type, array $having): int
    {
        // The values as JSON writes them choose the rows; the payload read decides, so a text that only quotes
        // `"extension":"loyalty"` and another job's own `extension` further in are not taken for it.
        $likes = [];
        array_walk_recursive($having, static function (mixed $value) use (&$likes): void {
            $likes[] = '%' . addcslashes(mb_strtolower(trim((string) json_encode($value), '"')), '%_\\') . '%';
        });

        return $this->forgetWhich($type, [implode(' AND ', array_fill(0, \count($likes), 'LOWER(payload) LIKE ?')), $likes], static fn(string $payload): bool => self::has($payload, $having));
    }

    /**
     * Whether the payload has these values where they are here.
     *
     * @param array<array-key, mixed> $having
     */
    private static function has(string $payload, array $having): bool
    {
        $read = json_decode($payload, true);

        return \is_array($read) && array_replace_recursive($read, $having) === $read;
    }

    /**
     * @param array{string, list<string>}    $where a condition on the payload and last error, and its values
     * @param \Closure(string, string): bool $which given the payload as stored and the last error
     */
    private function forgetWhich(string $type, array $where, \Closure $which): int
    {
        $connection = $this->tables->connection();
        $jobs = $this->tables->jobs();
        $ids = [];
        $rows = $connection->iterateAssociative(
            "SELECT id, payload, last_error FROM {$this->tables->jobs()} WHERE type = ?" . ($where[0] === '' ? '' : ' AND ' . $where[0]),
            [$type, ...$where[1]],
        );
        foreach ($rows as $row) {
            if ($which(\is_string($row['payload']) ? $row['payload'] : '', \is_string($row['last_error']) ? $row['last_error'] : '')) {
                $ids[] = is_numeric($row['id']) ? (int) $row['id'] : 0;
            }
        }
        $this->transactions->run(static function () use ($connection, $ids, $jobs): void {
            foreach (array_chunk($ids, 500) as $chunk) {
                $connection->executeStatement("DELETE FROM {$jobs} WHERE id IN (?)", [$chunk], [ArrayParameterType::INTEGER]);
            }
        });

        return \count($ids);
    }

    public function fail(QueuedJob $job, string $error, \DateTimeImmutable $at): void
    {
        $this->transactions->run(function () use ($job, $error, $at): void {
            $connection = $this->tables->connection();
            $removed = $connection->executeStatement("DELETE FROM {$this->tables->jobs()} WHERE id = ? AND version = ?", [(int) $job->id, $job->version]);
            if ($removed === 0) {
                // Pushed again while it ran: the change deserves its own attempts.
                $this->release([(int) $job->id]);

                return;
            }
            $connection->insert($this->tables->failed(), [
                'queue' => $job->queue,
                'type' => $job->type,
                'unique_key' => $job->uniqueKey,
                'payload' => (string) wp_json_encode((object) $job->payload),
                'error' => $error === '' ? 'No reason given.' : $error,
                'attempts' => $job->attempts,
                'failed_at' => UtcDateTimeType::text($at),
            ]);
        });
    }

    public function record(array $byType, \DateTimeImmutable $hour): void
    {
        $this->transactions->run(function () use ($byType, $hour): void {
            foreach ($byType as $type => $counts) {
                $this->tables->connection()->executeStatement(
                    "INSERT INTO {$this->tables->stats()} (hour, type, done, retried, failed, runtime_ms) VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE done = done + ?, retried = retried + ?, failed = failed + ?, runtime_ms = runtime_ms + ?",
                    [UtcDateTimeType::text($hour), $type, $counts['done'], $counts['retried'], $counts['failed'], $counts['ms'], $counts['done'], $counts['retried'], $counts['failed'], $counts['ms']],
                );
            }
        });
    }

    public function pending(string $type): int
    {
        return self::int($this->tables->connection()->fetchOne("SELECT COUNT(*) FROM {$this->tables->jobs()} WHERE type = ?", [$type]));
    }

    public function waitingByQueue(\DateTimeImmutable $now): array
    {
        return $this->waiting('queue', $now);
    }

    public function waitingByType(\DateTimeImmutable $now): array
    {
        return $this->waiting('type', $now);
    }

    public function scheduled(\DateTimeImmutable $now, int $limit): array
    {
        $moment = UtcDateTimeType::text($now);
        $rows = $this->tables->connection()->fetchAllAssociative(
            \sprintf(
                'SELECT id, type, unique_key, payload, available_at FROM %s WHERE available_at > ? AND (locked_until IS NULL OR locked_until <= ?) ORDER BY available_at, id LIMIT %d',
                $this->tables->jobs(),
                max(1, $limit),
            ),
            [$moment, $moment],
        );

        return array_map(static fn(array $row): ScheduledJobView => new ScheduledJobView(
            (string) self::int($row['id']),
            \is_string($row['type']) ? $row['type'] : '',
            \is_string($row['unique_key']) ? $row['unique_key'] : null,
            self::payload($row['payload']),
            self::moment($row['available_at']) ?? '',
        ), $rows);
    }

    public function history(\DateTimeImmutable $since): array
    {
        $rows = $this->tables->connection()->fetchAllAssociative(
            "SELECT hour, type, done, retried, failed, runtime_ms FROM {$this->tables->stats()} WHERE hour >= ? ORDER BY hour, type",
            [UtcDateTimeType::text($since)],
        );

        return array_map(static function (array $row): JobCounts {
            $jobs = self::int($row['done']) + self::int($row['retried']) + self::int($row['failed']);

            return new JobCounts(
                self::moment($row['hour']) ?? '',
                \is_string($row['type']) ? $row['type'] : '',
                self::int($row['done']),
                self::int($row['retried']),
                self::int($row['failed']),
                $jobs === 0 ? 0 : intdiv(self::int($row['runtime_ms']), $jobs),
            );
        }, $rows);
    }

    public function pruneStats(\DateTimeImmutable $before): void
    {
        $this->transactions->run(fn() => $this->tables->connection()->executeStatement("DELETE FROM {$this->tables->stats()} WHERE hour < ?", [UtcDateTimeType::text($before)]));
    }

    public function waitingOfType(string $type, \DateTimeImmutable $now): WaitingJobs
    {
        // job_type_waiting (type, available_at, locked_until) holds every column read: the type's rows only, from the index.
        return $this->waiting('type', $now, $type)[$type] ?? new WaitingJobs();
    }

    /**
     * @param 'queue'|'type' $by
     * @param string|null    $only the one name to count, for a WHERE on its index; all when null
     *
     * @return array<string, WaitingJobs>
     */
    private function waiting(string $by, \DateTimeImmutable $now, ?string $only = null): array
    {
        $moment = UtcDateTimeType::text($now);
        // Those ahead that failed before (a retry sets last_error, a reschedule clears it): a range of the index
        // over what is scheduled ahead, usually few, then their rows.
        $retrying = [];
        foreach ($this->tables->connection()->fetchAllAssociative(
            "SELECT {$by} AS name, COUNT(*) AS n FROM {$this->tables->jobs()}
             WHERE " . ($only === null ? '' : "{$by} = ? AND ") . "available_at > ? AND (locked_until IS NULL OR locked_until <= ?) AND last_error IS NOT NULL GROUP BY {$by}",
            [...($only === null ? [] : [$only]), $moment, $moment],
        ) as $row) {
            $retrying[\is_string($row['name']) ? $row['name'] : ''] = self::int($row['n']);
        }
        $rows = $this->tables->connection()->fetchAllAssociative(
            "SELECT {$by} AS name,
                    SUM(available_at <= ? AND (locked_until IS NULL OR locked_until <= ?)) AS due,
                    SUM(locked_until > ?) AS running,
                    SUM(available_at > ? AND (locked_until IS NULL OR locked_until <= ?)) AS later,
                    MIN(CASE WHEN available_at > ? THEN available_at END) AS next_at,
                    MIN(CASE WHEN available_at <= ? THEN available_at END) AS oldest_at
             FROM {$this->tables->jobs()}" . ($only === null ? '' : " WHERE {$by} = ?") . " GROUP BY {$by} ORDER BY {$by}",
            [$moment, $moment, $moment, $moment, $moment, $moment, $moment, ...($only === null ? [] : [$only])],
        );
        $waiting = [];
        foreach ($rows as $row) {
            $name = \is_string($row['name']) ? $row['name'] : '';
            $waiting[$name] = new WaitingJobs(
                self::int($row['due']),
                self::int($row['running']),
                self::int($row['later']) - ($retrying[$name] ?? 0),
                self::moment($row['next_at']),
                self::moment($row['oldest_at']),
                $retrying[$name] ?? 0,
            );
        }

        return $waiting;
    }

    /**
     * @param list<int> $ids
     */
    private function release(array $ids): void
    {
        $this->tables->connection()->executeStatement(
            "UPDATE {$this->tables->jobs()} SET locked_until = NULL, locked_by = NULL WHERE id IN (" . implode(', ', array_fill(0, \count($ids), '?')) . ')',
            $ids,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : null;
        if (!\is_array($decoded)) {
            return [];
        }
        $payload = [];
        foreach ($decoded as $key => $value) {
            $payload[(string) $key] = $value;
        }

        return $payload;
    }

    /** ISO 8601 in UTC, as the database keeps it. */
    public static function moment(mixed $value): ?string
    {
        return \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC'))->format(\DATE_ATOM) : null;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}

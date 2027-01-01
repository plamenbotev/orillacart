<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use OrillaCart\Jobs\Application\Dto\JobCounts;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\ScheduledJobView;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Application\Dto\WaitingJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Domain\JobKey;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * The queue in the jobs table (MySQL 8.0, MariaDB 10.6). Unique jobs upsert one row per type and key and count
 * up its version; workers look for what is due without a lock, then lock the job they take by its id with FOR UPDATE SKIP LOCKED
 * in a short transaction, so each takes different jobs and none waits for another. Each claim has a name of its own (locked_by), and only it settles its job (PLAN
 * 1553); it finishes one only at the version it claimed. Every write is in the shop's transaction (PLAN 1159): the
 * work's own when one is open, so a job pushed with an order is kept or dropped with it, else one of its own.
 *
 * The keyed jobs a transaction pushes are written at its very end, sorted (Transactions::last()): their rows are
 * shared by many requests, and one pushed early in a checkout would keep every other that pushes it waiting until the
 * order is saved, or end in a deadlock. What a transaction reads of the queue, it reads with what it pushed.
 */
final readonly class DbalJobQueue implements JobQueue
{
    private const int CHUNK = 500;
    /** How many jobs due a claim looks at, and how often: as many workers can take one each without looking again. */
    private const int SEEN = 20;
    private const int LOOKS = 5;

    public function __construct(private JobTables $tables, private Transactions $transactions) {}

    public function push(array $jobs, \DateTimeImmutable $now): void
    {
        $this->transactions->run(function () use ($jobs, $now): void {
            // One without a key is a row of its own, which nobody else waits for.
            $this->insert(array_values(array_filter($jobs, static fn(NewJob $job): bool => $job->uniqueKey === null)), $now);
            foreach ($jobs as $job) {
                if ($job->uniqueKey !== null) {
                    $this->atTheEnd(QueueChange::push($job, $now));
                }
            }
        });
    }

    private function atTheEnd(QueueChange $change): void
    {
        $this->transactions->last($this->tables->jobs(), $change, $this->write(...));
    }

    /** @return list<mixed> what the transaction open now did to the keyed jobs and has not written yet */
    private function gathered(): array
    {
        return $this->transactions->isOpen() ? $this->transactions->gathered($this->tables->jobs()) : [];
    }

    /** Before a transaction reads the queue: what it pushed is there to read. Its end writes the same again. */
    private function writePushed(): void
    {
        $this->write($this->gathered());
    }

    /** @param list<mixed> $changes */
    private function write(array $changes): void
    {
        $now = QueueChange::at($changes);
        if ($now !== null) {
            $this->upsert(QueueChange::jobs($changes), $now);
        }
    }

    /** @param list<NewJob> $jobs without a key */
    private function insert(array $jobs, \DateTimeImmutable $now): void
    {
        foreach (array_chunk($jobs, self::CHUNK) as $chunk) {
            [$values, $parameters] = self::values($chunk, $now, array_fill(0, \count($chunk), 0));
            $this->tables->connection()->executeStatement("INSERT INTO {$this->tables->jobs()} {$values}", $parameters);
        }
    }

    /**
     * Written sorted by id, so everyone locks the jobs in one order, each with its place as it was pushed.
     *
     * @param array<string, NewJob> $jobs by id, as they were pushed
     */
    private function upsert(array $jobs, \DateTimeImmutable $now): void
    {
        $table = $this->tables->jobs();
        $runs = "{$table}.locked_until > ?";
        // Not pushed since it was claimed: its time is that of the run going on, and past.
        $unchanged = "{$table}.version = {$table}.claimed_version";
        $moment = UtcDateTimeType::text($now);
        $pushed = array_flip(array_keys($jobs));
        ksort($jobs, \SORT_STRING);
        $ahead = array_map(static fn(string $id, int $written): int => $pushed[$id] - $written, array_keys($jobs), array_keys(array_values($jobs)));
        foreach (array_chunk(array_values($jobs), self::CHUNK) as $at => $chunk) {
            [$values, $parameters] = self::values($chunk, $now, \array_slice($ahead, $at * self::CHUNK, self::CHUNK));
            $this->tables->connection()->executeStatement(
                "INSERT INTO {$table} {$values}
                 ON DUPLICATE KEY UPDATE available_at = IF({$runs} AND {$unchanged}, VALUES(available_at), LEAST(available_at, VALUES(available_at))),
                     attempts = IF({$runs}, attempts, 0), payload = VALUES(payload), last_error = NULL, version = version + 1",
                [...$parameters, $moment, $moment],
            );
        }
    }

    /**
     * @param non-empty-list<NewJob> $jobs
     * @param list<int>              $ahead by how many places each was pushed after where it is written (before: negative)
     *
     * @return array{string, list<?string>} the columns and rows of an INSERT, and their values
     */
    private static function values(array $jobs, \DateTimeImmutable $now, array $ahead): array
    {
        $created = UtcDateTimeType::text($now);

        return [
            '(id, queue, type, unique_key, payload, available_at, created_at, version, attempts, place) VALUES ' . implode(', ', array_map(static fn(int $ahead): string => \sprintf('(?, ?, ?, ?, ?, ?, ?, ' . JobTables::NEW_VERSION . ', 0, UUID_SHORT() %+d)', $ahead), $ahead)),
            array_merge(...array_map(static fn(NewJob $job): array => [JobKey::id($job->type, $job->uniqueKey), $job->queue, $job->type, $job->uniqueKey, self::json($job->payload), UtcDateTimeType::text($job->availableAt), $created], $jobs)),
        ];
    }

    public function add(NewJob $job, \DateTimeImmutable $now): bool
    {
        if (array_any(QueueChange::jobs($this->gathered()), static fn(NewJob $pushed): bool => $pushed->type === $job->type && $pushed->uniqueKey === $job->uniqueKey)) {
            return false;
        }

        // INSERT IGNORE: the primary key, made of the type and key, decides, so two adding at once add one.
        return $this->transactions->run(function () use ($job, $now): bool {
            [$values, $parameters] = self::values([$job], $now, [0]);

            return $this->tables->connection()->executeStatement("INSERT IGNORE INTO {$this->tables->jobs()} {$values}", $parameters) > 0;
        });
    }

    public function claim(array $queues, string $worker, \DateTimeImmutable $now, \Closure $terms): array
    {
        $moment = UtcDateTimeType::text($now);
        $claim = mb_substr($worker, 0, 80) . ' ' . bin2hex(random_bytes(8));
        for ($look = 0; $look < self::LOOKS; ++$look) {
            $due = $this->longestDue($queues, $moment);
            if ($due === []) {
                return [];
            }
            $taken = $this->transactions->run(fn(): array => $this->take($due, $moment, $claim, $now, $terms));
            if ($taken !== []) {
                return $taken;
            }
            // Others took every one of them meanwhile: look at those due after them.
        }

        return [];
    }

    /**
     * Takes the first of the jobs seen due that nobody took since and, where its handler works in batches, others of
     * its type never tried.
     *
     * @param list<string>                  $due
     * @param \Closure(string): StartedJob $terms
     *
     * @return list<QueuedJob>
     */
    private function take(array $due, string $moment, string $claim, \DateTimeImmutable $now, \Closure $terms): array
    {
        $rows = [];
        foreach ($due as $id) {
            $rows = $this->lock([$id], $moment);
            if ($rows !== []) {
                break;
            }
        }
        if ($rows === []) {
            return [];
        }
        [$lane, $type] = [self::text($rows[0]['queue']), self::text($rows[0]['type'])];
        $started = $terms($type);
        if ($started->most > 1 && self::int($rows[0]['attempts']) === 0) {
            $more = $this->seen('type = ? AND queue = ? AND attempts = 0 AND id <> ? AND ', [$type, $lane, self::text($rows[0]['id'])], $moment, $started->most - 1);
            $rows = [...$rows, ...array_filter($this->lock($more, $moment), static fn(array $row): bool => self::int($row['attempts']) === 0)];
        }
        $ids = array_map(static fn(array $row): string => self::text($row['id']), $rows);
        $this->tables->connection()->executeStatement(
            "UPDATE {$this->tables->jobs()} SET locked_until = ?, locked_by = ?, claimed_version = version, attempts = attempts + 1 WHERE id IN (?)",
            [UtcDateTimeType::text($now->modify(\sprintf('+%d seconds', $started->seconds))), $claim, $ids],
            [2 => ArrayParameterType::STRING],
        );

        return array_map(static fn(array $row): QueuedJob => new QueuedJob(
            self::text($row['id']),
            self::text($row['queue']),
            self::text($row['type']),
            \is_string($row['unique_key']) ? $row['unique_key'] : null,
            self::payload($row['payload']),
            self::int($row['version']),
            self::int($row['attempts']) + 1,
            $claim,
        ), $rows);
    }

    /**
     * The jobs due longest in the lanes, or in all of them, read without a lock: a seek in an index for each lane.
     *
     * @param list<string> $queues
     *
     * @return list<string>
     */
    private function longestDue(array $queues, string $moment): array
    {
        if ($queues === []) {
            return $this->seen('', [], $moment, self::SEEN);
        }
        $one = "(SELECT id, available_at, place FROM {$this->tables->jobs()} WHERE queue = ? AND available_at <= ? AND (locked_until IS NULL OR locked_until <= ?) ORDER BY available_at, place LIMIT " . self::SEEN . ')';

        return array_map(self::text(...), $this->tables->connection()->fetchFirstColumn(
            implode(' UNION ALL ', array_fill(0, \count($queues), $one)) . ' ORDER BY available_at, place LIMIT ' . self::SEEN,
            array_merge(...array_map(static fn(string $queue): array => [$queue, $moment, $moment], $queues)),
        ));
    }

    /**
     * The jobs due that no worker has, the longest due first, read without a lock.
     *
     * @param list<int|string> $parameters the condition's
     *
     * @return list<string>
     */
    private function seen(string $condition, array $parameters, string $moment, int $limit): array
    {
        return array_map(self::text(...), $this->tables->connection()->fetchFirstColumn(
            "SELECT id FROM {$this->tables->jobs()} WHERE {$condition}available_at <= ? AND (locked_until IS NULL OR locked_until <= ?) ORDER BY available_at, place LIMIT {$limit}",
            [...$parameters, $moment, $moment],
        ));
    }

    /**
     * Locks those of the jobs still due and free, without waiting for one being taken. By id and nothing else: a
     * locking read that looks for what is due locks every entry of the index it passes, the jobs just finished
     * too, and two such reads, or one and a push, end in a deadlock.
     *
     * @param list<string> $ids
     *
     * @return list<array<string, mixed>> the longest due first
     */
    private function lock(array $ids, string $moment): array
    {
        return $ids === [] ? [] : $this->tables->connection()->fetchAllAssociative(
            "SELECT id, queue, type, unique_key, payload, version, attempts FROM {$this->tables->jobs()} FORCE INDEX (PRIMARY)
             WHERE id IN (?) AND available_at <= ? AND (locked_until IS NULL OR locked_until <= ?) ORDER BY available_at, place FOR UPDATE SKIP LOCKED",
            [$ids, $moment, $moment],
            [ArrayParameterType::STRING],
        );
    }

    public function complete(QueuedJob $job): bool
    {
        return $this->transactions->run(function () use ($job): bool {
            $done = $this->settled($job, "DELETE FROM {$this->tables->jobs()}") || $this->release($job);
            if ($done && $this->failedBefore($job) === true) {
                // The same work failed before: done now, so the shop is no longer told it is waiting.
                $this->tables->connection()->executeStatement("DELETE FROM {$this->tables->failed()} WHERE id = ?", [$job->id]);
            }

            return $done;
        });
    }

    public function next(QueuedJob $job, array $payload, \DateTimeImmutable $now): bool
    {
        return $this->transactions->run(fn(): bool => $this->settled(
            $job,
            "UPDATE {$this->tables->jobs()} SET payload = ?, available_at = ?, attempts = 0, locked_until = NULL, locked_by = NULL, last_error = NULL",
            [self::json($payload), UtcDateTimeType::text($now)],
        ) || $this->release($job));
    }

    public function reschedule(QueuedJob $job, \DateTimeImmutable $at): bool
    {
        return $this->transactions->run(fn(): bool => $this->settled(
            $job,
            "UPDATE {$this->tables->jobs()} SET available_at = ?, attempts = 0, locked_until = NULL, locked_by = NULL, last_error = NULL",
            [UtcDateTimeType::text($at)],
        ) || $this->release($job));
    }

    public function retry(QueuedJob $job, string $error, \DateTimeImmutable $at): bool
    {
        return $this->transactions->run(fn(): bool => $this->settled(
            $job,
            "UPDATE {$this->tables->jobs()} SET available_at = ?, last_error = ?, locked_until = NULL, locked_by = NULL",
            [UtcDateTimeType::text($at), $error],
            // Pushed again while it ran, for later maybe: what failed is still tried again when it would have been, and
            // its attempts still count, or one that pushes itself and fails would never be given up.
        ) || $this->mine($job, "UPDATE {$this->tables->jobs()} SET available_at = LEAST(available_at, ?), locked_until = NULL, locked_by = NULL", [UtcDateTimeType::text($at)]));
    }

    public function fail(QueuedJob $job, string $error, \DateTimeImmutable $at): bool
    {
        return $this->transactions->run(function () use ($job, $error, $at): bool {
            $mine = $this->tables->connection()->fetchOne("SELECT 1 FROM {$this->tables->jobs()} WHERE id = ? AND locked_by = ? AND version = claimed_version FOR UPDATE", [$job->id, $job->claim]) !== false;
            if (!$mine || $this->failedBefore($job) === false) {
                // Pushed again while it ran, or its earlier failure is being retried: that deserves its own attempts.
                return $this->release($job);
            }
            $this->settled($job, "DELETE FROM {$this->tables->jobs()}");
            $this->tables->connection()->executeStatement(
                "INSERT INTO {$this->tables->failed()} (id, queue, type, unique_key, payload, error, attempts, failed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE queue = VALUES(queue), payload = VALUES(payload), error = VALUES(error), attempts = VALUES(attempts), failed_at = VALUES(failed_at)",
                [$job->id, $job->queue, $job->type, $job->uniqueKey, self::json($job->payload), $error === '' ? 'No reason given.' : $error, $job->attempts, UtcDateTimeType::text($at)],
            );

            return true;
        });
    }

    /**
     * The earlier failure of a job this transaction has locked: locked too (true), none (null), or had by another, as a
     * shop that retries it (false). Never waited for: a retry has the failures first and waits for the jobs.
     */
    private function failedBefore(QueuedJob $job): ?bool
    {
        $connection = $this->tables->connection();
        if ($connection->fetchOne("SELECT 1 FROM {$this->tables->failed()} WHERE id = ?", [$job->id]) === false) {
            return null;
        }

        return $connection->fetchOne("SELECT 1 FROM {$this->tables->failed()} WHERE id = ? FOR UPDATE SKIP LOCKED", [$job->id]) !== false;
    }

    /**
     * Ends the run of a job not pushed again since, when it is still this claim's: whether it was.
     *
     * @param list<string> $parameters the statement's
     */
    private function settled(QueuedJob $job, string $statement, array $parameters = []): bool
    {
        return $this->mine($job, $statement, $parameters, ' AND version = claimed_version');
    }

    /** Ends the run of a job pushed again while it ran: what was pushed has attempts of its own. */
    private function release(QueuedJob $job): bool
    {
        return $this->mine($job, "UPDATE {$this->tables->jobs()} SET locked_until = NULL, locked_by = NULL, attempts = 0");
    }

    /** @param list<string> $parameters */
    private function mine(QueuedJob $job, string $statement, array $parameters = [], string $and = ''): bool
    {
        return $this->tables->connection()->executeStatement("{$statement} WHERE id = ? AND locked_by = ?{$and}", [...$parameters, $job->id, $job->claim]) > 0;
    }

    public function cancel(string $type, string $uniqueKey, \DateTimeImmutable $now): bool
    {
        return $this->transactions->run(function () use ($type, $uniqueKey, $now): bool {
            $pushed = $this->takeBack(static fn(NewJob $job): bool => $job->type === $type && $job->uniqueKey === $uniqueKey);

            $id = JobKey::id($type, $uniqueKey);
            // Looked for first: a delete that finds nothing locks the gap where others push until the transaction ends.
            $there = $this->tables->connection()->fetchOne("SELECT 1 FROM {$this->tables->jobs()} WHERE id = ?", [$id]) !== false;

            return ($there && $this->tables->connection()->executeStatement(
                "DELETE FROM {$this->tables->jobs()} WHERE id = ? AND (locked_until IS NULL OR locked_until <= ?)",
                [$id, UtcDateTimeType::text($now)],
            ) > 0) || $pushed > 0;
        });
    }

    /**
     * Takes back what the open transaction has pushed of those and not written yet; how many.
     *
     * @param \Closure(NewJob): bool $which
     */
    private function takeBack(\Closure $which): int
    {
        $pushed = \count(array_filter(QueueChange::jobs($this->gathered()), $which));
        if ($pushed > 0) {
            $this->atTheEnd(QueueChange::takeBack($which));
        }

        return $pushed;
    }

    public function forgetWith(string $type, array $having): int
    {
        // The values as JSON writes them choose the rows; the payload read decides, so a text that only quotes
        // `"extension":"loyalty"` and another job's own `extension` further in are not taken for it.
        $likes = [];
        array_walk_recursive($having, static function (mixed $value) use (&$likes): void {
            $likes[] = '%' . addcslashes(mb_strtolower(trim((string) json_encode($value), '"')), '%_\\') . '%';
        });

        return $this->forgetWhich($type, [implode(' AND ', array_fill(0, \count($likes), 'LOWER(payload) LIKE ?')), $likes], static fn(array $payload): bool => array_replace_recursive($payload, $having) === $payload);
    }

    public function forgetWhere(string $type, \Closure $which): int
    {
        return $this->forgetWhich($type, ['', []], $which);
    }

    /**
     * @param array{string, list<string>}           $where a condition on the payload, and its values
     * @param \Closure(array<string, mixed>): bool $which given the payload
     */
    private function forgetWhich(string $type, array $where, \Closure $which): int
    {
        $this->writePushed();
        $connection = $this->tables->connection();
        $jobs = $this->tables->jobs();
        $ids = [];
        $rows = $connection->iterateAssociative("SELECT id, payload FROM {$jobs} WHERE type = ?" . ($where[0] === '' ? '' : ' AND ' . $where[0]), [$type, ...$where[1]]);
        foreach ($rows as $row) {
            if ($which(self::payload($row['payload']))) {
                $ids[] = self::text($row['id']);
            }
        }
        sort($ids, \SORT_STRING);

        // Read again under a lock, by id: one pushed since may be about somebody else now (PLAN 1555).
        return $this->transactions->run(function () use ($connection, $ids, $jobs, $type, $which): int {
            $this->takeBack(static fn(NewJob $job): bool => $job->type === $type && $which($job->payload));
            $forgotten = 0;
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $still = [];
                foreach ($connection->fetchAllAssociative("SELECT id, payload FROM {$jobs} WHERE id IN (?) ORDER BY id FOR UPDATE", [$chunk], [ArrayParameterType::STRING]) as $row) {
                    if ($which(self::payload($row['payload']))) {
                        $still[] = self::text($row['id']);
                    }
                }
                if ($still !== []) {
                    $forgotten += (int) $connection->executeStatement("DELETE FROM {$jobs} WHERE id IN (?)", [$still], [ArrayParameterType::STRING]);
                }
            }

            return $forgotten;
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
        $this->writePushed();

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
                'SELECT id, type, unique_key, payload, available_at FROM %s WHERE available_at > ? AND (locked_until IS NULL OR locked_until <= ?) ORDER BY available_at, place LIMIT %d',
                $this->tables->jobs(),
                max(1, $limit),
            ),
            [$moment, $moment],
        );

        return array_map(static fn(array $row): ScheduledJobView => new ScheduledJobView(
            self::text($row['id']),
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
        $this->writePushed();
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
                    MIN(CASE WHEN available_at > ? AND (locked_until IS NULL OR locked_until <= ?) THEN available_at END) AS next_at,
                    MIN(CASE WHEN available_at <= ? AND (locked_until IS NULL OR locked_until <= ?) THEN available_at END) AS oldest_at
             FROM {$this->tables->jobs()}" . ($only === null ? '' : " WHERE {$by} = ?") . " GROUP BY {$by} ORDER BY {$by}",
            [...array_fill(0, 9, $moment), ...($only === null ? [] : [$only])],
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

    /** @param array<string, mixed> $payload */
    private static function json(array $payload): string
    {
        // Never stored as nothing: a text that is not UTF-8 keeps the rest of it, and what JSON cannot hold is refused.
        return json_encode((object) $payload, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PRESERVE_ZERO_FRACTION);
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

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}

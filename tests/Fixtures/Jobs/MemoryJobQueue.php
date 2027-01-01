<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\Dto\JobCounts;
use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\Dto\ScheduledJobView;
use OrillaCart\Jobs\Application\Dto\WaitingJobs;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Tests\Fixtures\RolledBackWithTransactions;

/**
 * The queue in memory, as DbalJobQueue keeps it; failed jobs move to $failed. As strict as its table (PLAN 1199): a
 * transaction of the shop's rolled back takes back what it pushed. A push outside one is not refused, as the real
 * queue opens a transaction of its own for it.
 */
final class MemoryJobQueue implements JobQueue
{
    use RolledBackWithTransactions;

    /** @var array<int, array{queue: string, type: string, key: ?string, payload: array<string, mixed>, version: int, attempts: int, at: \DateTimeImmutable, lockedUntil: ?\DateTimeImmutable, error: ?string, claim: ?string, claimedVersion: ?int}> by id */
    public array $jobs = [];
    public MemoryFailedJobs $failed;
    /** @var array<string, array<string, array{done: int, retried: int, failed: int, ms: int}>> by hour, then type */
    public array $stats = [];
    private int $nextId = 1;
    private int $claims = 0;

    public function __construct()
    {
        $this->failed = new MemoryFailedJobs($this);
    }

    public function push(array $jobs, \DateTimeImmutable $now): void
    {
        foreach ($jobs as $job) {
            $existing = $job->uniqueKey === null ? null : $this->find($job->type, $job->uniqueKey);
            if ($existing !== null) {
                $old = $this->jobs[$existing];
                $runs = $old['lockedUntil'] !== null && $old['lockedUntil'] > $now;
                $this->set($existing, ['version' => $old['version'] + 1, 'payload' => $job->payload, 'attempts' => $runs ? $old['attempts'] : 0, 'error' => null, 'at' => $runs && $old['version'] === $old['claimedVersion'] ? $job->availableAt : min($old['at'], $job->availableAt)]);
                continue;
            }
            $this->jobs[$this->nextId++] = ['queue' => $job->queue, 'type' => $job->type, 'key' => $job->uniqueKey, 'payload' => $job->payload, 'version' => 1, 'attempts' => 0, 'at' => $job->availableAt, 'lockedUntil' => null, 'error' => null, 'claim' => null, 'claimedVersion' => null];
        }
    }

    public function add(NewJob $job, \DateTimeImmutable $now): bool
    {
        if ($job->uniqueKey !== null && $this->find($job->type, $job->uniqueKey) !== null) {
            return false;
        }
        $this->push([$job], $now);

        return true;
    }

    public function cancel(string $type, string $uniqueKey, \DateTimeImmutable $now): bool
    {
        $id = $this->find($type, $uniqueKey);
        if ($id === null || ($this->jobs[$id]['lockedUntil'] !== null && $this->jobs[$id]['lockedUntil'] > $now)) {
            return false;
        }
        unset($this->jobs[$id]);

        return true;
    }

    public function forgetWith(string $type, array $having): int
    {
        return $this->forgetWhere($type, static fn(array $payload): bool => array_replace_recursive($payload, $having) === $payload);
    }

    public function forgetWhere(string $type, \Closure $which): int
    {
        $forgotten = 0;
        foreach ($this->jobs as $id => $job) {
            if ($job['type'] === $type && $which($job['payload'])) {
                unset($this->jobs[$id]);
                ++$forgotten;
            }
        }

        return $forgotten;
    }

    public function claim(array $queues, string $worker, \DateTimeImmutable $now, \Closure $terms): array
    {
        $due = array_filter($this->jobs, static fn(array $job): bool => ($queues === [] || \in_array($job['queue'], $queues, true)) && $job['at'] <= $now && ($job['lockedUntil'] === null || $job['lockedUntil'] <= $now));
        uksort($due, static fn(int $a, int $b): int => [$due[$a]['at'], $a] <=> [$due[$b]['at'], $b]);
        $first = array_key_first($due);
        if ($first === null) {
            return [];
        }
        $started = $terms($due[$first]['type']);
        // Only jobs never tried start together.
        $together = $due[$first]['attempts'] > 0
            ? [$first => $due[$first]]
            : array_filter($due, static fn(array $job): bool => $job['attempts'] === 0 && $job['type'] === $due[$first]['type'] && $job['queue'] === $due[$first]['queue']);
        $claimed = [];
        $claim = $worker . ' ' . ++$this->claims;
        foreach (\array_slice($together, 0, $started->most, true) as $id => $job) {
            $this->set($id, ['lockedUntil' => $now->modify("+{$started->seconds} seconds"), 'attempts' => $job['attempts'] + 1, 'claim' => $claim, 'claimedVersion' => $job['version']]);
            $claimed[] = new QueuedJob((string) $id, $job['queue'], $job['type'], $job['key'], $job['payload'], $job['version'], $job['attempts'] + 1, $claim);
        }

        return $claimed;
    }

    public function complete(QueuedJob $job): bool
    {
        if (!$this->claimed($job)) {
            return false;
        }
        if ($this->current($job)) {
            unset($this->jobs[(int) $job->id]);
        } else {
            $this->release($job);
        }
        $this->failed->done($job->type, $job->uniqueKey);

        return true;
    }

    public function next(QueuedJob $job, array $payload, \DateTimeImmutable $now): bool
    {
        return $this->settle($job, ['payload' => $payload, 'at' => $now, 'attempts' => 0, 'error' => null]);
    }

    public function reschedule(QueuedJob $job, \DateTimeImmutable $at): bool
    {
        return $this->settle($job, ['at' => $at, 'attempts' => 0, 'error' => null]);
    }

    public function retry(QueuedJob $job, string $error, \DateTimeImmutable $at): bool
    {
        if ($this->claimed($job) && !$this->current($job)) {
            // Pushed again while it ran: its attempts still count.
            $this->set((int) $job->id, ['at' => min($this->jobs[(int) $job->id]['at'], $at), 'lockedUntil' => null, 'claim' => null]);

            return true;
        }

        return $this->settle($job, ['at' => $at, 'error' => $error]);
    }

    public function fail(QueuedJob $job, string $error, \DateTimeImmutable $at): bool
    {
        if (!$this->current($job)) {
            return $this->release($job);
        }
        unset($this->jobs[(int) $job->id]);
        $this->failed->add(new FailedJobView('', $job->queue, $job->type, $job->uniqueKey, $job->payload, $error, $job->attempts, $at->format(\DATE_ATOM)));

        return true;
    }

    /** A failed job back in the queue: into the one of its key that is there, which keeps its payload. */
    public function putBack(FailedJobView $failed, \DateTimeImmutable $now): void
    {
        $id = $failed->uniqueKey === null ? null : $this->find($failed->type, $failed->uniqueKey);
        if ($id === null) {
            $this->push([new NewJob($failed->queue, $failed->type, $failed->payload, $failed->uniqueKey, $now)], $now);

            return;
        }
        $job = $this->jobs[$id];
        $this->set($id, ['version' => $job['version'] + 1, 'at' => min($job['at'], $now), 'attempts' => $job['lockedUntil'] > $now ? $job['attempts'] : 0, 'error' => null]);
    }

    public function record(array $byType, \DateTimeImmutable $hour): void
    {
        foreach ($byType as $type => $counts) {
            $old = $this->stats[$hour->format(\DATE_ATOM)][$type] ?? ['done' => 0, 'retried' => 0, 'failed' => 0, 'ms' => 0];
            $this->stats[$hour->format(\DATE_ATOM)][$type] = ['done' => $old['done'] + $counts['done'], 'retried' => $old['retried'] + $counts['retried'], 'failed' => $old['failed'] + $counts['failed'], 'ms' => $old['ms'] + $counts['ms']];
        }
    }

    public function pending(string $type): int
    {
        return \count(array_filter($this->jobs, static fn(array $job): bool => $job['type'] === $type));
    }

    public function waitingByQueue(\DateTimeImmutable $now): array
    {
        return $this->waiting('queue', $now);
    }

    public function waitingByType(\DateTimeImmutable $now): array
    {
        return $this->waiting('type', $now);
    }

    public function waitingOfType(string $type, \DateTimeImmutable $now): WaitingJobs
    {
        return $this->waiting('type', $now)[$type] ?? new WaitingJobs();
    }

    public function scheduled(\DateTimeImmutable $now, int $limit): array
    {
        $later = array_filter($this->jobs, static fn(array $job): bool => $job['at'] > $now && ($job['lockedUntil'] === null || $job['lockedUntil'] <= $now));
        uasort($later, static fn(array $a, array $b): int => $a['at'] <=> $b['at']);
        $scheduled = [];
        foreach (\array_slice($later, 0, $limit, true) as $id => $job) {
            $scheduled[] = new ScheduledJobView((string) $id, $job['type'], $job['key'], $job['payload'], $job['at']->format(\DATE_ATOM));
        }

        return $scheduled;
    }

    public function history(\DateTimeImmutable $since): array
    {
        $history = [];
        ksort($this->stats);
        foreach ($this->stats as $hour => $types) {
            if (new \DateTimeImmutable($hour) < $since) {
                continue;
            }
            ksort($types);
            foreach ($types as $type => $counts) {
                $jobs = $counts['done'] + $counts['retried'] + $counts['failed'];
                $history[] = new JobCounts($hour, $type, $counts['done'], $counts['retried'], $counts['failed'], $jobs === 0 ? 0 : intdiv($counts['ms'], $jobs));
            }
        }

        return $history;
    }

    public function pruneStats(\DateTimeImmutable $before): void
    {
        $this->stats = array_filter($this->stats, static fn(string $hour): bool => new \DateTimeImmutable($hour) >= $before, ARRAY_FILTER_USE_KEY);
    }

    private function find(string $type, string $key): ?int
    {
        foreach ($this->jobs as $id => $job) {
            if ($job['type'] === $type && $job['key'] === $key) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @param array{version?: int, attempts?: int, at?: \DateTimeImmutable, payload?: array<string, mixed>, lockedUntil?: ?\DateTimeImmutable, error?: ?string, claim?: ?string, claimedVersion?: int} $changes
     */
    private function set(int $id, array $changes): void
    {
        $job = $this->jobs[$id];
        $this->jobs[$id] = [
            'queue' => $job['queue'],
            'type' => $job['type'],
            'key' => $job['key'],
            'payload' => $changes['payload'] ?? $job['payload'],
            'version' => $changes['version'] ?? $job['version'],
            'attempts' => $changes['attempts'] ?? $job['attempts'],
            'at' => $changes['at'] ?? $job['at'],
            'lockedUntil' => \array_key_exists('lockedUntil', $changes) ? $changes['lockedUntil'] : $job['lockedUntil'],
            'error' => \array_key_exists('error', $changes) ? $changes['error'] : $job['error'],
            'claim' => \array_key_exists('claim', $changes) ? $changes['claim'] : $job['claim'],
            'claimedVersion' => $changes['claimedVersion'] ?? $job['claimedVersion'],
        ];
    }

    private function current(QueuedJob $job): bool
    {
        return $this->claimed($job) && $this->jobs[(int) $job->id]['version'] === $job->version;
    }

    /** Whether the job is still this claim's. */
    private function claimed(QueuedJob $job): bool
    {
        return ($this->jobs[(int) $job->id]['claim'] ?? null) === $job->claim;
    }

    /** Ends the run of a job pushed again while it ran: what was pushed has attempts of its own. */
    private function release(QueuedJob $job): bool
    {
        if (!$this->claimed($job)) {
            return false;
        }
        $this->set((int) $job->id, ['lockedUntil' => null, 'claim' => null, 'attempts' => 0]);

        return true;
    }

    /** @param array{attempts?: int, at?: \DateTimeImmutable, payload?: array<string, mixed>, error?: ?string} $changes */
    private function settle(QueuedJob $job, array $changes): bool
    {
        if (!$this->current($job)) {
            return $this->release($job);
        }
        $this->set((int) $job->id, $changes + ['lockedUntil' => null, 'claim' => null]);

        return true;
    }

    /**
     * @return array<string, WaitingJobs>
     */
    private function waiting(string $by, \DateTimeImmutable $now): array
    {
        $counts = [];
        foreach ($this->jobs as $job) {
            $name = $by === 'queue' ? $job['queue'] : $job['type'];
            $count = $counts[$name] ?? ['due' => 0, 'running' => 0, 'later' => 0, 'retrying' => 0, 'next' => null, 'oldest' => null];
            if ($job['lockedUntil'] !== null && $job['lockedUntil'] > $now) {
                ++$count['running'];
            } elseif ($job['at'] <= $now) {
                ++$count['due'];
                $count['oldest'] = min($count['oldest'] ?? $job['at'], $job['at']);
            } else {
                ++$count[$job['error'] !== null ? 'retrying' : 'later'];
                $count['next'] = min($count['next'] ?? $job['at'], $job['at']);
            }
            $counts[$name] = $count;
        }

        return array_map(static fn(array $count): WaitingJobs => new WaitingJobs($count['due'], $count['running'], $count['later'], $count['next']?->format(\DATE_ATOM), $count['oldest']?->format(\DATE_ATOM), retrying: $count['retrying']), $counts);
    }
}

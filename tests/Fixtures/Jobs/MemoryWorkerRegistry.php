<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\Heartbeat;
use OrillaCart\Jobs\Application\Dto\WorkerView;
use OrillaCart\Jobs\Application\WorkerRegistry;
use OrillaCart\Tests\Fixtures\MappedKeys;

/**
 * What the workers tell the shop, in memory, as the site keeps it: moments in UTC to the second, a worker's name and
 * lanes cut to its columns, the workers by name.
 */
final class MemoryWorkerRegistry implements WorkerRegistry
{
    public bool $cronOff = false;
    /** @var array<string, WorkerView> */
    public array $workers = [];
    /** @var array<string, ?\DateTimeImmutable> by worker */
    private array $busyUntil = [];
    public ?\DateTimeImmutable $restart = null;
    public ?\DateTimeImmutable $cron = null;
    /** @var array{worker: string, reason: string, at: \DateTimeImmutable}|null */
    public ?array $leftOut = null;

    public function leftOut(string $worker, string $reason, \DateTimeImmutable $at): void
    {
        $this->leftOut = ['worker' => $worker, 'reason' => $reason, 'at' => self::second($at)];
    }

    public function leftOutBy(): ?array
    {
        return $this->leftOut;
    }

    public function heartbeat(Heartbeat $beat): void
    {
        $name = mb_substr($beat->worker, 0, 100);
        $queues = array_values(array_filter(explode(',', mb_substr(implode(',', $beat->queues), 0, 255)), static fn(string $queue): bool => $queue !== ''));
        $this->workers[$name] = new WorkerView($name, $queues, self::second($beat->startedAt)->format(\DATE_ATOM), self::second($beat->now)->format(\DATE_ATOM), $beat->working?->type, $beat->jobsDone, $beat->memory);
        $this->busyUntil[$name] = $beat->busyUntil();
        uksort($this->workers, MappedKeys::order(...));
    }

    public function forget(string $worker): void
    {
        unset($this->workers[$worker]);
    }

    public function workers(\DateTimeImmutable $since, ?\DateTimeImmutable $now = null): array
    {
        return array_values(array_filter($this->workers, fn(WorkerView $worker): bool => new \DateTimeImmutable($worker->seenAt) >= $since || ($now !== null && ($this->busyUntil[$worker->name] ?? null) > $now)));
    }

    public function prune(\DateTimeImmutable $before): void
    {
        $this->workers = array_filter($this->workers, static fn(WorkerView $worker): bool => new \DateTimeImmutable($worker->seenAt) >= $before);
    }

    public function restartRequestedAt(): ?\DateTimeImmutable
    {
        return $this->restart;
    }

    public function requestRestart(\DateTimeImmutable $at): void
    {
        $this->restart = self::second($at);
    }

    public function cronRanAt(): ?\DateTimeImmutable
    {
        return $this->cron;
    }

    public function cronRan(\DateTimeImmutable $at): void
    {
        $this->cron = self::second($at);
    }

    public function cronDisabled(): bool
    {
        return $this->cronOff;
    }

    /** The moment as the site keeps it: in UTC, to the second. */
    private static function second(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . $at->getTimestamp());
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\Heartbeat;
use OrillaCart\Jobs\Application\Dto\WorkerView;
use OrillaCart\Jobs\Application\WorkerRegistry;

final class MemoryWorkerRegistry implements WorkerRegistry
{
    public bool $cronOff = false;
    /** @var array<string, WorkerView> */
    public array $workers = [];
    public ?\DateTimeImmutable $restart = null;
    public ?\DateTimeImmutable $cron = null;
    /** @var array{worker: string, reason: string, at: \DateTimeImmutable}|null */
    public ?array $leftOut = null;

    public function leftOut(string $worker, string $reason, \DateTimeImmutable $at): void
    {
        $this->leftOut = ['worker' => $worker, 'reason' => $reason, 'at' => $at];
    }

    public function leftOutBy(): ?array
    {
        return $this->leftOut;
    }

    public function heartbeat(Heartbeat $beat): void
    {
        $this->workers[$beat->worker] = new WorkerView($beat->worker, $beat->queues, $beat->startedAt->format(\DATE_ATOM), $beat->now->format(\DATE_ATOM), $beat->working, $beat->jobsDone, $beat->memory);
    }

    public function forget(string $worker): void
    {
        unset($this->workers[$worker]);
    }

    public function workers(\DateTimeImmutable $since): array
    {
        return array_values(array_filter($this->workers, static fn(WorkerView $worker): bool => new \DateTimeImmutable($worker->seenAt) >= $since));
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
        $this->restart = $at;
    }

    public function cronRanAt(): ?\DateTimeImmutable
    {
        return $this->cron;
    }

    public function cronRan(\DateTimeImmutable $at): void
    {
        $this->cron = $at;
    }

    public function cronDisabled(): bool
    {
        return $this->cronOff;
    }
}

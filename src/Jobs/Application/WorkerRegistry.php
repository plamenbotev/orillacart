<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

use OrillaCart\Jobs\Application\Dto\Heartbeat;
use OrillaCart\Jobs\Application\Dto\WorkerView;

/**
 * What workers tell the shop, read as it is now (not from a per-request cache): each worker's last sign of life,
 * when they were asked to restart, and when WP-Cron last ran the jobs.
 */
interface WorkerRegistry
{
    public function heartbeat(Heartbeat $beat): void;

    public function forget(string $worker): void;

    /**
     * @param \DateTimeImmutable|null $now with it, those too whose job may take until after then, however long ago they were seen
     *
     * @return list<WorkerView> seen since $since, by name
     */
    public function workers(\DateTimeImmutable $since, ?\DateTimeImmutable $now = null): array;

    /** Removes workers not seen since $before. */
    public function prune(\DateTimeImmutable $before): void;

    public function restartRequestedAt(): ?\DateTimeImmutable;

    public function requestRestart(\DateTimeImmutable $at): void;

    public function cronRanAt(): ?\DateTimeImmutable;

    public function cronRan(\DateTimeImmutable $at): void;

    /**
     * A network worker leaves the site out (JobSites::apart()): plugins or theme, what the site has that the worker
     * did not load.
     */
    public function leftOut(string $worker, string $reason, \DateTimeImmutable $at): void;

    /** @return array{worker: string, reason: string, at: \DateTimeImmutable}|null the last network worker to say so */
    public function leftOutBy(): ?array;

    /** Whether the site turned off WP-Cron's runs on visits (DISABLE_WP_CRON): a server's cron has to run it. */
    public function cronDisabled(): bool;
}

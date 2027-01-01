<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

/**
 * A worker's sign of life: what it serves, since when, and what it is doing now.
 */
final readonly class Heartbeat
{
    /**
     * @param list<string> $queues   the lanes it serves; none: every lane
     * @param StartedJob|null $working what it is on
     * @param int          $jobsDone jobs done since it started
     * @param int          $memory   bytes
     */
    public function __construct(
        public string $worker,
        public array $queues,
        public \DateTimeImmutable $startedAt,
        public \DateTimeImmutable $now,
        public ?StartedJob $working,
        public int $jobsDone,
        public int $memory,
    ) {}

    /** Until when what it is on may take; null while it waits for work. */
    public function busyUntil(): ?\DateTimeImmutable
    {
        return $this->working === null ? null : $this->now->modify(\sprintf('+%d seconds', $this->working->seconds));
    }
}

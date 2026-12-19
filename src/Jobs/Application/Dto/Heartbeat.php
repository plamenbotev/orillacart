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
     * @param string|null  $working  the job type it is on
     * @param int          $jobsDone jobs done since it started
     * @param int          $memory   bytes
     */
    public function __construct(
        public string $worker,
        public array $queues,
        public \DateTimeImmutable $startedAt,
        public \DateTimeImmutable $now,
        public ?string $working,
        public int $jobsDone,
        public int $memory,
    ) {}
}

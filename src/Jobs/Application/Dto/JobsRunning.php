<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

/**
 * Whether anything runs the background jobs, and how many failed: what the status checks ask, read without
 * counting what waits, which a large reindex makes slow to count (PLAN 1180).
 */
final readonly class JobsRunning
{
    /**
     * @param 'workers'|'cron'|'none' $runner  what runs the queue: workers, WP-Cron, or nothing lately
     * @param list<WorkerView>        $workers the workers alive now
     */
    public function __construct(
        public string $runner,
        public array $workers,
        public ?string $cronRanAt,
        public bool $cronDisabled,
        public int $failed,
    ) {}
}

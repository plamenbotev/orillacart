<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

/**
 * The jobs of a type or lane that wait: due now, running, waiting to be tried again after an error, or scheduled
 * ahead. Whether work is left to do is unfinished(), the one count of it (design 79): before, six places summed
 * their own, and four left out the jobs waiting to be tried again (F17, F41).
 */
final readonly class WaitingJobs
{
    /**
     * @param int     $due     due now, not running
     * @param int     $running claimed by a worker
     * @param int     $later    scheduled ahead on purpose, as for a sale that starts
     * @param ?string $nextAt   when the soonest scheduled one is due, ISO 8601
     * @param ?string $oldestAt when the longest-waiting due one became due, ISO 8601
     * @param int     $retrying failed, and waiting to be tried again
     */
    public function __construct(
        public int $due = 0,
        public int $running = 0,
        public int $later = 0,
        public ?string $nextAt = null,
        public ?string $oldestAt = null,
        public int $retrying = 0,
    ) {}

    /** The jobs not done yet: due, running, or waiting to be tried again. Those scheduled ahead are not. */
    public function unfinished(): int
    {
        return $this->due + $this->running + $this->retrying;
    }
}

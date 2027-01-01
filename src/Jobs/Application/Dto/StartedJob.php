<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

/**
 * What a worker starts on: a type of job, and how long it has it for.
 */
final readonly class StartedJob
{
    /**
     * @param int $seconds how long before another worker may take it over
     * @param int $most    how many jobs of the type start together, at most
     */
    public function __construct(
        public string $type,
        public int $seconds,
        public int $most = 1,
    ) {}
}

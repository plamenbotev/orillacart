<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

/**
 * A job a worker claimed, at the version it claimed.
 */
final readonly class QueuedJob
{
    /**
     * @param array<string, mixed> $payload
     * @param int                  $attempts this one included
     * @param string               $claim    this claim's own name: who takes the job over later has another
     */
    public function __construct(
        public string $id,
        public string $queue,
        public string $type,
        public ?string $uniqueKey,
        public array $payload,
        public int $version,
        public int $attempts,
        public string $claim = '',
    ) {}

    /** What was pushed, in a word: the same each time it is tried, and another for the same work pushed again. */
    public function pushed(): string
    {
        return "{$this->id}:{$this->version}";
    }
}

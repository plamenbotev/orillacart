<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\BatchHandler;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\HearsWhenSettled;

/** A handler that does its jobs many at once: it records each batch, and fails one that holds a broken job. */
final class BatchingHandler implements BatchHandler, HearsWhenSettled
{
    /** @var list<non-empty-list<?string>> the keys of each batch */
    public array $batches = [];
    /** @var list<string> keys whose job breaks the batch it is in */
    public array $broken = [];
    /** @var (\Closure(): void)|null */
    public ?\Closure $whenSettled = null;

    public static function type(): string
    {
        return 'test.batch';
    }

    public static function queue(): string
    {
        return 'test';
    }

    public function maxAttempts(): int
    {
        return 3;
    }

    public function retryAfter(int $attempt): int
    {
        return 10;
    }

    public function lockSeconds(): int
    {
        return 60;
    }

    public function batchSize(): int
    {
        return 3;
    }

    public function handle(QueuedJob $job): ?JobOutcome
    {
        return $this->handleMany([$job])[$job->id] ?? null;
    }

    public function handleMany(array $jobs): array
    {
        $keys = array_map(static fn(QueuedJob $job): ?string => $job->uniqueKey, $jobs);
        $this->batches[] = $keys;
        if (array_intersect($keys, $this->broken) !== []) {
            throw new \RuntimeException('One of them is broken.');
        }

        return [];
    }

    public function settled(): void
    {
        if ($this->whenSettled !== null) {
            ($this->whenSettled)();
        }
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return 'Batch';
    }
}

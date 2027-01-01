<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;

/** A second type of job beside RecordingHandler's, which does its jobs in one go and keeps the keys it was given. */
final class NamedHandler implements JobHandler
{
    /** @var list<list<?string>> the keys of each batch */
    public array $batches = [];

    public static function type(): string
    {
        return 'test.other';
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

    public function handle(array $jobs, JobProgress $progress): array
    {
        $this->batches[] = array_map(static fn(QueuedJob $job): ?string => $job->uniqueKey, $jobs);

        return [];
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return 'Other';
    }
}

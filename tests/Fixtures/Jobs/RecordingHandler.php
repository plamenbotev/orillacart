<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;

/**
 * A handler that records the jobs it was given and does what the test tells it per key: throw, or return an outcome.
 */
final class RecordingHandler implements JobHandler
{
    /** @var list<?string> the keys of the jobs, as they ran */
    public array $ran = [];
    /** @var array<string, JobOutcome|\Throwable> by key */
    public array $outcomes = [];
    public int $lock = 300;
    /** @var (\Closure(QueuedJob): void)|null looks at the job while it runs */
    public ?\Closure $during = null;

    public static function type(): string
    {
        return 'test.record';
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
        return 10 * $attempt;
    }

    public function lockSeconds(): int
    {
        return $this->lock;
    }

    public function handle(QueuedJob $job): ?JobOutcome
    {
        $this->ran[] = $job->uniqueKey;
        if ($this->during !== null) {
            ($this->during)($job);
        }
        $outcome = $this->outcomes[(string) $job->uniqueKey] ?? null;

        return $outcome instanceof \Throwable ? throw $outcome : $outcome;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return "Record {$uniqueKey}";
    }
}

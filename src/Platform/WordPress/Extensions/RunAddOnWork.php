<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\ShowsPayload;

/**
 * Runs what the add-ons left for later (AddOnJobs). The job names the call as the add-on declares it, found among what
 * is registered when it runs: an add-on switched off since, or one that no longer has it, fails the job, which the
 * shop can retry once it is back.
 */
final readonly class RunAddOnWork implements JobHandler, ShowsPayload
{
    public const string TYPE = 'addon.run';
    public const string QUEUE = 'addons';

    public function __construct(private WordPressExtensions $extensions) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function queue(): string
    {
        return self::QUEUE;
    }

    public function maxAttempts(): int
    {
        return 5;
    }

    public function retryAfter(int $attempt): int
    {
        return min(3600, 60 * 4 ** ($attempt - 1));
    }

    public function lockSeconds(): int
    {
        return 300;
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($jobs as $job) {
            $call = self::callIn($job->payload);
            $method = $this->extensions->call($call);
            $outcome = null;
            if ($method === null) {
                $outcome = JobOutcome::fail(\sprintf('No active add-on has "%s": it was switched off or changed since. Retry once it is back.', $call));
            } else {
                try {
                    $method->call(\is_array($job->payload['arguments'] ?? null) ? array_values($job->payload['arguments']) : []);
                } catch (\Throwable $e) {
                    $outcome = JobOutcome::retry(\sprintf('%s: %s', $method->name(), $e->getMessage()));
                }
            }
            $progress->done($job, $outcome);
        }

        return [];
    }

    /** Which call it is; what it is given may name anyone. */
    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['call' => true]);
    }

    /** The job's name, not the key the add-on chose. */
    public function shownKey(string $uniqueKey): string
    {
        return implode(':', \array_slice(explode(':', $uniqueKey, 3), 0, 2));
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \sprintf('Add-on: %s', self::callIn($payload));
    }

    /** @param array<string, mixed> $payload */
    private static function callIn(array $payload): string
    {
        return \is_string($payload['call'] ?? null) ? $payload['call'] : '?';
    }
}

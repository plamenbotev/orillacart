<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Background\GiveUp;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\LeavesNoFailedJob;
use OrillaCart\Jobs\Application\ShowsPayload;

/**
 * Runs what the add-ons left for later (AddOnJobs). The job names the call as the add-on declares it, found among what
 * is registered when it runs: an add-on switched off since, or one that no longer has it, fails the job, which the
 * shop can retry once it is back.
 */
final readonly class RunAddOnWork implements JobHandler, LeavesNoFailedJob, ShowsPayload
{
    public const string TYPE = 'addon.run';
    public const string QUEUE = 'addons';
    /** In the payload of a job that is not kept when it fails for good. */
    public const string DROPPED = 'dropped_when_failed';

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
        foreach ($progress->oneByOne($jobs) as $job) {
            $call = self::callIn($job->payload);
            $method = $this->extensions->call($call);
            $outcome = null;
            if ($method === null) {
                $outcome = JobOutcome::fail(\sprintf('No active add-on has "%s": it was switched off or changed since. Retry once it is back.', $call));
            } else {
                try {
                    $method->call(\is_array($job->payload['arguments'] ?? null) ? array_values($job->payload['arguments']) : []);
                } catch (GiveUp $e) {
                    $outcome = JobOutcome::fail(\sprintf('%s: %s', $method->name(), $e->getMessage()));
                } catch (\Throwable $e) {
                    $outcome = JobOutcome::retry(\sprintf('%s: %s', $method->name(), $e->getMessage()));
                }
            }
            $progress->done($job, $outcome);
        }

        return [];
    }

    public function leavesNoFailedJob(QueuedJob $job): bool
    {
        return ($job->payload[self::DROPPED] ?? false) === true;
    }

    /** Which call it is, and of what it is given only what its job names: the rest may name anyone. */
    public function shownPayload(array $payload): array
    {
        $call = self::callIn($payload);
        $shows = $this->extensions->job($call)->shows ?? [];
        $given = \is_array($payload['arguments'] ?? null) ? array_values($payload['arguments']) : [];
        $named = [];
        foreach ($this->extensions->call($call)?->parameters() ?? [] as $at => $name) {
            if (\in_array($name, $shows, true) && \array_key_exists($at, $given)) {
                $named[$name] = $given[$at];
            }
        }

        return array_intersect_key($payload, ['call' => true]) + ($named === [] ? [] : ['arguments' => $named]);
    }

    /** The job's name, not the key the add-on chose. */
    public function shownKey(string $uniqueKey): string
    {
        return implode(':', \array_slice(explode(':', $uniqueKey, 3), 0, 2));
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        $shown = $this->shownPayload($payload)['arguments'] ?? [];
        $said = [];
        foreach (\is_array($shown) ? $shown : [] as $name => $value) {
            if (\is_scalar($value)) {
                $said[] = $name . ': ' . (\is_bool($value) ? json_encode($value) : $value);
            }
        }

        return \sprintf('Add-on: %s%s', self::callIn($payload), $said === [] ? '' : ' (' . implode(', ', $said) . ')');
    }

    /** @param array<string, mixed> $payload */
    private static function callIn(array $payload): string
    {
        return \is_string($payload['call'] ?? null) ? $payload['call'] : '?';
    }
}

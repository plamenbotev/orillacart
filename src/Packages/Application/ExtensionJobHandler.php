<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\LeavesNoFailedJob;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Packages\Application\Dto\PackageManifest;
use OrillaCart\Packages\Domain\HandlerFailed;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Scripting\Domain\Ops;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The job that runs an extension's handler in the background: an `on <event>` handler after the event, a `job
 * "name"` handler the script pushed, an `every` schedule's turn. The payload names the extension, the handler by
 * what it declares (kind, name, and which of those of that name), and the arguments: the handler is found in the
 * files that run when the job runs, so an update that adds or reorders functions does not hand the job to
 * another (PLAN 1004); one the files no longer declare fails the job. A handler that says unavailable is tried again later; one that broke is a failure of the
 * extension and the job fails.
 */
final readonly class ExtensionJobHandler implements JobHandler, LeavesNoFailedJob, ShowsPayload
{
    public const string TYPE = 'extension.run';
    public const string QUEUE = 'extensions';
    /** In the payload of a job that tells an extension a person was erased: it holds their email, and is never kept as failed. */
    public const string ERASURE = 'erasure';

    /** In the payload: the handler, as declared (PLAN 1004). */
    public const string DECLARED = 'declared';

    public function __construct(private PackageService $packages, private ScriptRunner $runner, private LoggerInterface $logger = new NullLogger()) {}

    /**
     * The handler of a declaration as the payload keeps it: its kind, its name (an event's: the event), and which of
     * the declarations of that kind and name it is.
     *
     * @param array{kind: string, words: list<string>, name: ?string, handler: ?string} $declaration
     *
     * @return array{string, string, int}
     */
    public static function declared(PackageManifest $manifest, array $declaration): array
    {
        $key = self::key($declaration);
        $nth = 0;
        foreach ($manifest->ofKind($declaration['kind']) as $other) {
            if (self::key($other) !== $key) {
                continue;
            }
            if ($other['handler'] === $declaration['handler']) {
                break;
            }
            ++$nth;
        }

        return [$declaration['kind'], $key, $nth];
    }

    /** The method of the handler so declared in these files; null when they declare none. */
    public static function handlerOf(PackageManifest $manifest, mixed $declared): ?string
    {
        if (!\is_array($declared) || !\is_string($declared[0] ?? null) || !\is_string($declared[1] ?? null) || !\is_int($declared[2] ?? null)) {
            return null;
        }
        $nth = 0;
        foreach ($manifest->ofKind($declared[0]) as $declaration) {
            if (self::key($declaration) === $declared[1] && $nth++ === $declared[2]) {
                return $declaration['handler'];
            }
        }

        return null;
    }

    /** @param array{words: list<string>, name: ?string} $declaration */
    private static function key(array $declaration): string
    {
        return $declaration['name'] ?? ($declaration['words'][0] ?? '');
    }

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
        return 120;
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        $loaded = [];
        foreach ($this->packages->loaded(PackageState::Stopped) as $package) {
            $loaded[$package->slug] = $package;
        }
        foreach ($jobs as $job) {
            $slug = \is_string($job->payload['extension'] ?? null) ? $job->payload['extension'] : '';
            // Money a script packed for its job is money again, in its currency.
            $arguments = \is_array($job->payload['arguments'] ?? null) ? array_map(Ops::unpack(...), array_values($job->payload['arguments'])) : [];
            $package = $loaded[$slug] ?? null;
            $outcome = null;
            $method = $package === null ? null : self::handlerOf($package->manifest, $job->payload[self::DECLARED] ?? null);
            if ($package === null) {
                $outcome = JobOutcome::fail(\sprintf('The extension "%s" is gone.', $slug));
            } elseif ($method === null) {
                $outcome = JobOutcome::fail(\sprintf('The extension "%s" no longer has the handler this job was for (%s): it was changed since the job was queued.', $slug, \is_string($job->payload['what'] ?? null) ? $job->payload['what'] : 'unknown'));
            } elseif ($package->package->state() === PackageState::Stopped) {
                $outcome = JobOutcome::fail(\sprintf('The extension "%s" is stopped.', $slug));
            } else {
                try {
                    $this->runner->run($package, $method, $arguments);
                } catch (HandlerFailed $e) {
                    $outcome = $e->kind === HandlerFailed::UNAVAILABLE ? JobOutcome::retry($e->getMessage()) : JobOutcome::fail($e->getMessage());
                }
            }
            // A failed job is kept with its payload for the shop to look at, and this one's payload is the email
            // of a person erased: at its last attempt it is let go, and the shop's log says which extension was
            // not told, without the email.
            if ($outcome !== null && ($job->payload[self::ERASURE] ?? false) === true && (!$outcome->isRetry() || $job->attempts >= $this->maxAttempts())) {
                $this->logger->error('The extension "{extension}" was not told that a person was erased: what it keeps of them, here or at a service it uses, may still be there.', ['extension' => $slug]);
                $outcome = null;
            }
            $progress->done($job, $outcome);
        }

        return [];
    }

    /** A job that tells an extension a person was erased holds their email: however it fails, it is not kept. */
    public function leavesNoFailedJob(QueuedJob $job): bool
    {
        return ($job->payload[self::ERASURE] ?? false) === true;
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['extension' => true, 'what' => true, self::DECLARED => true, self::ERASURE => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        // The extension and its job; what follows is the key its script chose, which may name anyone.
        return implode(':', \array_slice(explode(':', $uniqueKey, 4), 0, 3));
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        $what = \is_string($payload['what'] ?? null) ? $payload['what'] : 'a handler';

        return \sprintf('Extension %s: %s', \is_string($payload['extension'] ?? null) ? $payload['extension'] : '?', $what);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\LeavesNoFailedJob;
use OrillaCart\Packages\Domain\HandlerFailed;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Scripting\Domain\Ops;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The job that runs an extension's handler in the background: an `on <event>` handler after the event, a `job
 * "name"` handler the script pushed, an `every` schedule's turn. The payload names the extension, the method and
 * the arguments. A handler that says unavailable is tried again later; one that broke is a failure of the
 * extension and the job fails.
 */
final readonly class ExtensionJobHandler implements JobHandler, LeavesNoFailedJob
{
    public const string TYPE = 'extension.run';
    public const string QUEUE = 'extensions';
    /** In the payload of a job that tells an extension a person was erased: it holds their email, and is never kept as failed. */
    public const string ERASURE = 'erasure';

    public function __construct(private PackageService $packages, private ScriptRunner $runner, private LoggerInterface $logger = new NullLogger()) {}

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
            $loaded[$package->package->slug()] = $package;
        }
        foreach ($jobs as $job) {
            $slug = \is_string($job->payload['extension'] ?? null) ? $job->payload['extension'] : '';
            $method = \is_string($job->payload['method'] ?? null) ? $job->payload['method'] : '';
            // Money a script packed for its job is money again, in its currency.
            $arguments = \is_array($job->payload['arguments'] ?? null) ? array_map(Ops::unpack(...), array_values($job->payload['arguments'])) : [];
            $package = $loaded[$slug] ?? null;
            $outcome = null;
            if ($package === null || $method === '') {
                $outcome = JobOutcome::fail(\sprintf('The extension "%s" is gone.', $slug));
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

    public function describe(array $payload, ?string $uniqueKey): string
    {
        $what = \is_string($payload['what'] ?? null) ? $payload['what'] : 'a handler';

        return \sprintf('Extension %s: %s', \is_string($payload['extension'] ?? null) ? $payload['extension'] : '?', $what);
    }
}

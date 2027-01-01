<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Jobs\Application\ShowsPayload;
use Psr\Clock\ClockInterface;

/**
 * Registers every object with the translation service, or takes back what its translators finished, in the
 * background: a shop's whole catalog of words is more than a request should wait for. Each job does one page of
 * objects and queues the next page (TranslationPackages::registerPage(), pullPage()), so a large catalogue is
 * done in steps that each end within the lock, and a worker stopped mid-way goes on from its page (PLAN 1098).
 * Queued once however often asked before it runs; asked while one walks its pages, it keeps its page and the walk
 * asked runs from the start after it ("pull_again", "register_again"), so objects it passed get their turn. Also one object's translations taken back, when the service
 * finished its job ("pull_one:{kind}:{id}"), and one object's translations to the service, when its save had too many
 * to send then. Each job is reported as it is done.
 */
final readonly class SyncTranslationPackages implements JobHandler, ShowsPayload
{
    public const string TYPE = 'translations.packages';
    public const string REGISTER = 'register';
    public const string PULL = 'pull';
    /** One object's translations to the service, after a save with many strings: "send:{kind}:{id}". */
    public const string SEND = 'send';
    /** One object's translations taken back, after the service finished its job: "pull_one:{kind}:{id}". */
    public const string PULL_ONE = 'pull_one';
    /** A walk asked for while one runs: it waits for that one to end, then starts its own from the first page. */
    public const string AGAIN = '_again';
    /** How often a walk asked again looks whether the one before it ended. */
    private const int WAIT_SECONDS = 60;

    public function __construct(
        private TranslationPackages $packages,
        private Jobs $jobs,
        private ClockInterface $clock,
    ) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function queue(): string
    {
        return 'translations';
    }

    public function maxAttempts(): int
    {
        return 3;
    }

    public function retryAfter(int $attempt): int
    {
        return 120 * $attempt;
    }

    /** One job: a page of objects registered or taken back (TranslationPackages::PAGE). */
    public function lockSeconds(): int
    {
        return 600;
    }

    public function registerAll(): void
    {
        if ($this->packages->active()) {
            $this->walk(self::REGISTER);
        }
    }

    public static function sendKey(string $kind, int $id): string
    {
        return self::SEND . ":{$kind}:{$id}";
    }

    public function pull(): void
    {
        if ($this->packages->active()) {
            $this->walk(self::PULL);
        }
    }

    /**
     * A walk from the first page, unless one walks already: that one keeps its page (a push would give it the empty
     * payload of a start), and this one is queued to start after it.
     */
    private function walk(string $key): void
    {
        if (!$this->jobs->pushUnlessQueued(self::TYPE, [], $key)) {
            $this->jobs->push(self::TYPE, [], $key . self::AGAIN);
        }
    }

    /** The service finished a job of the object's package: its translations alone are taken back. */
    public function pullOne(string $kind, int $id): void
    {
        if ($this->packages->active()) {
            $this->jobs->push(self::TYPE, ['kind' => $kind, 'id' => $id], self::PULL_ONE . ":{$kind}:{$id}");
        }
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        // Each job is settled as its exchange with the service is over, so a worker killed mid-batch repeats one.
        foreach ($progress->oneByOne($jobs) as $job) {
            $payload = $job->payload;
            $kind = \is_string($payload['kind'] ?? null) ? $payload['kind'] : null;
            $after = \is_int($payload['after'] ?? null) ? $payload['after'] : 0;
            if ($job->uniqueKey === self::REGISTER . self::AGAIN || $job->uniqueKey === self::PULL . self::AGAIN) {
                $walk = substr($job->uniqueKey, 0, -\strlen(self::AGAIN));
                $started = $this->jobs->pushUnlessQueued(self::TYPE, [], $walk);
                $progress->done($job, $started ? null : JobOutcome::reschedule($this->clock->now()->modify('+' . self::WAIT_SECONDS . ' seconds')));

                continue;
            }
            if ($job->uniqueKey === self::REGISTER || $job->uniqueKey === self::PULL || $job->uniqueKey === null) {
                $step = $job->uniqueKey === self::REGISTER ? $this->packages->registerPage($kind, $after) : $this->packages->pullPage($kind, $after);
                if (!$step->done()) {
                    // The same key: the job, kept with the next page, runs again once this one is reported.
                    $this->jobs->push(self::TYPE, ['kind' => $step->nextKind, 'after' => $step->nextAfter], $job->uniqueKey ?? self::PULL);
                }
            } elseif ($kind !== null && is_numeric($payload['id'] ?? null)) {
                str_starts_with($job->uniqueKey, self::SEND . ':') ? $this->packages->sendChanged($kind, (int) $payload['id']) : $this->packages->pullOne($kind, (int) $payload['id']);
            }
            $progress->done($job);
        }

        return [];
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['kind' => true, 'id' => true, 'after' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        $kind = \is_string($payload['kind'] ?? null) ? $payload['kind'] : '?';
        $id = is_numeric($payload['id'] ?? null) ? (string) $payload['id'] : '?';

        return match (true) {
            $uniqueKey === self::REGISTER, $uniqueKey === self::REGISTER . self::AGAIN => 'Hand the shop\'s words to the translation service',
            str_starts_with((string) $uniqueKey, self::SEND . ':') => \sprintf('Hand the translations of %s #%s to the translation service', $kind, $id),
            str_starts_with((string) $uniqueKey, self::PULL_ONE . ':') => \sprintf('Take back the translation service\'s translations of %s #%s', $kind, $id),
            default => 'Take back the translation service\'s translations',
        };
    }
}

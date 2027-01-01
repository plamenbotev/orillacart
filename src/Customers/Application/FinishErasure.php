<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\NamesPeople;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Shared\Domain\RuleViolation;

/**
 * Erases a person whose erasure was asked for and is not done (Erasures): succeeds once every add-on and the shop have
 * forgotten them. It holds their email until then; one that failed for good goes when the person is erased after all.
 */
final readonly class FinishErasure implements JobHandler, NamesPeople, ShowsPayload
{
    public const string TYPE = 'customers.erase';

    public function __construct(private Erasures $erasures) {}

    /** One erasure of a person at a time, by a key that does not say whose. */
    public static function keyOf(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function queue(): string
    {
        return 'privacy';
    }

    public static function emailsIn(array $payload): array
    {
        return [$payload['email'] ?? null];
    }

    /** Over several days: a service that is down, or an extension its maker has to correct. */
    public function maxAttempts(): int
    {
        return 10;
    }

    /** Ten minutes, forty, under three hours, under eleven, then daily. */
    public function retryAfter(int $attempt): int
    {
        return min(86400, 600 * 4 ** ($attempt - 1));
    }

    /** Every extension in turn, each of which may wait for a service of its own. */
    public function lockSeconds(): int
    {
        return 900;
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($progress->oneByOne($jobs) as $job) {
            $progress->done($job, $this->finish($job));
        }

        return [];
    }

    private function finish(QueuedJob $job): JobOutcome
    {
        $email = $job->payload['email'] ?? null;
        if (!\is_string($email)) {
            return JobOutcome::done();
        }
        try {
            for ($page = 1; !$this->erasures->erase($email, $page)['done']; ++$page);
        } catch (RuleViolation $e) {
            return JobOutcome::retry($e->getMessage());
        }

        return JobOutcome::done();
    }

    public function shownPayload(array $payload): array
    {
        return [];
    }

    public function shownKey(string $uniqueKey): ?string
    {
        return null;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return 'Erase a person who asked for it';
    }
}

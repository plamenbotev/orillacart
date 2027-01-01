<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Ordering\Application\OrderService;

/**
 * Repair the daily totals from the facts first, then count every order again. One step repairs a page of days
 * or queues the next thousand orders, so a large shop holds neither a request nor a worker for long. One asked for while it
 * runs starts it again from the beginning.
 */
final readonly class RebuildReports implements JobHandler, ShowsPayload
{
    public const string TYPE = 'reports.rebuild';
    /** Every step is the same job, so there is one rebuild at a time. */
    public const string KEY = 'all';
    private const int BATCH = 1000;

    public function __construct(
        private OrderService $orders,
        private Jobs $jobs,
        private ReportStore $store,
    ) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function queue(): string
    {
        return ProjectOrders::queue();
    }

    public function maxAttempts(): int
    {
        return 5;
    }

    public function retryAfter(int $attempt): int
    {
        return 30 * 2 ** ($attempt - 1);
    }

    public function lockSeconds(): int
    {
        return 1800;
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['after' => true, 'currency' => true, 'through' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        if (isset($payload['through'])) {
            return 'Counting daily sales again';
        }
        $after = $payload['after'] ?? 0;

        return \sprintf('Counting the orders after #%d again', \is_int($after) ? $after : 0);
    }

    public function handle(QueuedJob $job): JobOutcome
    {
        $after = \is_int($job->payload['after'] ?? null) ? $job->payload['after'] : 0;
        if ($after === 0) {
            $next = $this->store->rebuildDays(
                \is_string($job->payload['currency'] ?? null) ? $job->payload['currency'] : '',
                \is_string($job->payload['through'] ?? null) ? $job->payload['through'] : '',
            );
            if ($next !== null) {
                return JobOutcome::next($next);
            }
        }
        $ids = $this->orders->ids($after, self::BATCH);
        $this->jobs->pushMany(ProjectOrders::TYPE, array_map(static fn(int $id): array => ['key' => (string) $id, 'payload' => []], $ids));

        return \count($ids) === self::BATCH ? JobOutcome::next(['after' => $ids[\count($ids) - 1]]) : JobOutcome::done();
    }
}

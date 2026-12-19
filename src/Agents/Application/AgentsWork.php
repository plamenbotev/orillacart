<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Ordering\Domain\OrderSource;
use OrillaCart\Reports\Application\Dto\ReportQuery;
use OrillaCart\Reports\Application\Reports;
use OrillaCart\Reports\Domain\InvalidPeriod;
use OrillaCart\Shared\Domain\Text;
use Psr\Clock\ClockInterface;

/**
 * What agents did here in the last 30 days, for the owner (PLAN 695): by platform, the checkout sessions started,
 * handed to the buyer, completed and abandoned, the paid orders they became and their total as the sales report
 * counts them (test orders are not in it), and the last errors agents were answered.
 */
final readonly class AgentsWork
{
    public const int DAYS = 30;

    public function __construct(
        private AgentActivityLog $activity,
        private AgentErrors $errors,
        private Reports $reports,
        private ClockInterface $clock,
    ) {}

    /**
     * @return array{
     *     days: int,
     *     currency: string,
     *     platforms: list<array{platform: string, started: int, handed: int, completed: int, last: string, abandoned: int, orders: int, total: string}>,
     *     errors: list<array{at: string, platform: string|Text, operation: string, code: string, text: string}>
     * }
     */
    public function overview(): array
    {
        $sold = [];
        $currency = '';
        try {
            $sales = $this->reports->sales(new ReportQuery(compare: ReportQuery::NONE, limit: 100));
            $currency = $sales->frame->currency;
            foreach ($sales->sources as $source) {
                if (str_starts_with($source['key'], OrderSource::AGENT . ':')) {
                    $sold[substr($source['key'], \strlen(OrderSource::AGENT) + 1)] = $source;
                }
            }
        } catch (InvalidPeriod) {
            // No period, no sales to show beside the counts.
        }
        $platforms = [];
        foreach ($this->activity->since($this->clock->now()->modify('-' . (self::DAYS - 1) . ' days')) as $row) {
            $platforms[] = $row + [
                // A session neither completed nor still open: sessions last hours, so nearly all of the rest.
                'abandoned' => max(0, $row['started'] - $row['completed']),
                'orders' => $sold[$row['platform']]['orders'] ?? 0,
                'total' => $sold[$row['platform']]['total'] ?? '0',
            ];
        }

        // An unproven caller's error is under no platform's name: anyone may name any, unsigned.
        $errors = array_map(static fn(array $error): array => ['platform' => $error['platform'] === AgentErrors::UNPROVEN ? new Text('An agent that did not sign its request') : $error['platform']] + $error, $this->errors->last());

        return ['days' => self::DAYS, 'currency' => $currency, 'platforms' => $platforms, 'errors' => $errors];
    }
}

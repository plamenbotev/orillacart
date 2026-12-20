<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Application\Dto\AgentSales;
use OrillaCart\Ordering\Domain\OrderSource;
use OrillaCart\Reports\Application\Dto\ReportQuery;
use OrillaCart\Reports\Application\Reports;
use OrillaCart\Reports\Domain\InvalidPeriod;
use OrillaCart\Shared\Domain\Text;
use Psr\Clock\ClockInterface;

/**
 * What agents did here in the last 30 days, for the owner (PLAN 695): by platform, the checkout sessions started,
 * handed to the buyer, completed and abandoned, and the last errors agents were answered. The paid orders they
 * became and their total are apart (sales()), as they need the reports' right (PLAN 1152).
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
     * The paid orders agents' checkouts became, by platform, as the sales report counts them (test orders are not in it).
     */
    public function sales(): AgentSales
    {
        $sold = [];
        $currency = '';
        try {
            $sales = $this->reports->sales(new ReportQuery(compare: ReportQuery::NONE, limit: 100));
            $currency = $sales->frame->currency;
            foreach ($sales->sources as $source) {
                if (str_starts_with($source['key'], OrderSource::AGENT . ':')) {
                    $sold[substr($source['key'], \strlen(OrderSource::AGENT) + 1)] = ['orders' => $source['orders'], 'total' => $source['total']];
                }
            }
        } catch (InvalidPeriod) {
            // No period, no sales to show beside the counts.
        }

        return new AgentSales($currency, $sold);
    }

    /**
     * @param AgentSales|null $sales shown beside the counts; null for staff who may not see the reports
     *
     * @return array{
     *     days: int,
     *     platforms: list<array{platform: string, started: int, handed: int, completed: int, last: string, abandoned: int}>,
     *     errors: list<array{at: string, platform: string|Text, operation: string, code: string, text: string}>,
     *     sales: AgentSales|null
     * }
     */
    public function overview(?AgentSales $sales): array
    {
        $platforms = [];
        foreach ($this->activity->since($this->clock->now()->modify('-' . (self::DAYS - 1) . ' days')) as $row) {
            // A session neither completed nor still open: sessions last hours, so nearly all of the rest.
            $platforms[] = $row + ['abandoned' => max(0, $row['started'] - $row['completed'])];
        }

        // An unproven caller's error is under no platform's name: anyone may name any, unsigned.
        $errors = array_map(static fn(array $error): array => ['platform' => $error['platform'] === AgentErrors::UNPROVEN ? new Text('An agent that did not sign its request') : $error['platform']] + $error, $this->errors->last());

        return ['days' => self::DAYS, 'platforms' => $platforms, 'errors' => $errors, 'sales' => $sales];
    }
}

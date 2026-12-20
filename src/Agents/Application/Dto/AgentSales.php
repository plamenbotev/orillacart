<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * The paid orders agents' checkouts became in the last 30 days, and their total, by platform, as the sales report
 * counts them (test orders are not in it). Sales are the reports' to show (PLAN 1152): the agents' settings show
 * them only to staff who may see the reports.
 */
#[Shows(Capability::VIEW_REPORTS)]
final readonly class AgentSales
{
    /**
     * @param array<string, array{orders: int, total: string}> $platforms by platform
     */
    public function __construct(
        public string $currency,
        public array $platforms,
    ) {}
}

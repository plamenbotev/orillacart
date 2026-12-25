<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Application;

use OrillaCart\Reports\Domain\OrderFacts;

/**
 * Where the reports keep what they count of each order.
 */
interface ReportStore
{
    /**
     * Forgets what was kept of the orders, and keeps the facts given instead, all at once.
     *
     * @param list<int>        $orderIds every order the batch covers, also those that are gone
     * @param list<OrderFacts> $facts    of the orders that still exist
     */
    public function replace(array $orderIds, array $facts): void;

    /**
     * Recount a page of daily totals from the existing facts. Start at the beginning with no cursor.
     *
     * @return array{currency: string, through: string}|null where to resume, or null once the days are current
     */
    public function rebuildDays(string $currency = '', string $through = ''): ?array;
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Reports;

use OrillaCart\Reports\Application\ReportStore;
use OrillaCart\Reports\Domain\OrderFacts;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * The reports' facts in memory. As MySQL's, a batch is written in a transaction of its own when none is open, so
 * nothing refuses it outside one; inside one it is rolled back with it.
 */
final class InMemoryReportStore implements ReportStore
{
    use WrittenInTransactions;

    /** @var array<int, OrderFacts> */
    public array $facts = [];

    public function rebuildDays(string $currency = '', string $through = ''): ?array
    {
        // The in-memory store keeps no separate totals that could be out of step with its facts.
        return null;
    }

    public function replace(array $orderIds, array $facts): void
    {
        OrderFacts::coveredBy($orderIds, $facts);
        foreach ($orderIds as $id) {
            unset($this->facts[$id]);
        }
        foreach ($facts as $fact) {
            $this->facts[$fact->order->orderId] = $fact;
        }
    }
}

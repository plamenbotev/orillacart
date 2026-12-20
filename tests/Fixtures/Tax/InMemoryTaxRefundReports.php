<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\TaxRefundReport;
use OrillaCart\Tax\Domain\TaxRefundReports;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryTaxRefundReports implements TaxRefundReports
{
    use WrittenInTransactions;

    /** @var array<string, TaxRefundReport> by reference */
    public array $reports = [];

    /** As the table: the reference cut to its column, compared as its _ci collation compares. */
    public function reported(string $reference): bool
    {
        $reference = mb_substr($reference, 0, TaxRefundReport::MAX_REFERENCE_LENGTH);
        foreach ($this->reports as $report) {
            if (MappedKeys::same($report->reference(), $reference)) {
                return true;
            }
        }

        return false;
    }

    public function record(TaxRefundReport $report): void
    {
        $this->written('A tax refund report');
        MappedKeys::refuseDuplicate($report, $this->reports);
        $this->reports[$report->reference()] = $report;
    }
}

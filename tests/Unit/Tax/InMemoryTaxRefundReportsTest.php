<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Domain\TaxRefundReports;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxRefundReports;
use OrillaCart\Tests\Fixtures\Tax\TaxRefundReportsContract;

/** The refunds reported, in memory, to the same contract as the site's (DoctrineTaxRefundReportsTest). */
final class InMemoryTaxRefundReportsTest extends TaxRefundReportsContract
{
    private ImmediateTransactions $transactions;
    private InMemoryTaxRefundReports $reports;

    protected function setUp(): void
    {
        $this->reports = new InMemoryTaxRefundReports();
        $this->reports->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function reports(): TaxRefundReports
    {
        return $this->reports;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}

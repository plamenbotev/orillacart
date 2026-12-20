<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Domain\TaxRefundReports;
use OrillaCart\Tax\Infrastructure\Doctrine\DoctrineTaxRefundReports;
use OrillaCart\Tests\Fixtures\Tax\TaxRefundReportsContract;

/** The refunds reported, in MySQL, to the same contract as the tests' (InMemoryTaxRefundReportsTest). */
final class DoctrineTaxRefundReportsTest extends TaxRefundReportsContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        $this->deleteOwn('tax_refund_reports', 'reference LIKE %s', self::PREFIX . '%');
    }

    protected function reports(): TaxRefundReports
    {
        return new DoctrineTaxRefundReports($this->entities());
    }
}

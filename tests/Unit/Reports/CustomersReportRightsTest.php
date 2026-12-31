<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Reports;

use OrillaCart\Reports\Application\Dto\CustomersReport;
use OrillaCart\Reports\Application\Dto\ReportFrame;
use OrillaCart\Reports\Application\Dto\SalesTotals;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\ShownRights;
use PHPUnit\Framework\TestCase;

/** The customers report names who spent the most: staff who may see the reports but not the customers get it without them. */
final class CustomersReportRightsTest extends TestCase
{
    public function testTheCustomersNamedNeedTheCustomersRightAndTheReportWithoutThemDoesNot(): void
    {
        $report = new CustomersReport(self::frame(), new SalesTotals(), null, [], [['customer_id' => 7, 'name' => 'Ada Lovelace', 'orders' => 2, 'total' => '40']]);

        self::assertContains(Capability::VIEW_CUSTOMERS, ShownRights::of($report));
        self::assertNotContains(Capability::VIEW_CUSTOMERS, ShownRights::of($report->withoutNames()));
        self::assertSame([], $report->withoutNames()->top);
    }

    private static function frame(): ReportFrame
    {
        return new ReportFrame('2026-12-01', '2026-12-20', 'day', null, null, 'EUR', 'paid', [], 0);
    }
}

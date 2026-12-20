<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Tax\Domain\TaxRefundReport;
use OrillaCart\Tax\Domain\TaxRefundReports;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the refunds reported to tax services does, the site's and the tests' alike (PLAN 1160): none
 * until recorded; one recorded is found by its reference as the database compares it (letter case aside, cut to its
 * column as it was kept); and a reference is recorded once.
 */
abstract class TaxRefundReportsContract extends TestCase
{
    /** Each run's own references begin with this. */
    protected const string PREFIX = 'c1160-refund-';

    private string $run = '';

    abstract protected function reports(): TaxRefundReports;

    /** Runs the work as the shop does: in one of its transactions. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testOneRecordedIsFoundByItsReferenceAsTheDatabaseComparesIt(): void
    {
        $reports = $this->reports();
        $reference = $this->reference('Re-7');
        self::assertFalse($reports->reported($reference), 'none until recorded');

        $this->inTransaction(static fn() => $reports->record(new TaxRefundReport($reference, 7, new \DateTimeImmutable('2026-12-20 10:00:00 UTC'))));
        $this->forget();

        self::assertTrue($reports->reported($reference));
        self::assertTrue($reports->reported(mb_strtoupper($reference)), 'letter case aside');
        self::assertFalse($reports->reported($this->reference('Re-8')));
    }

    public function testAReferenceTooLongIsFoundAsItWasKept(): void
    {
        $reports = $this->reports();
        $long = $this->reference(str_repeat('x', TaxRefundReport::MAX_REFERENCE_LENGTH));
        $this->inTransaction(static fn() => $reports->record(new TaxRefundReport($long, 7, new \DateTimeImmutable('2026-12-20 10:00:00 UTC'))));
        $this->forget();

        self::assertTrue($reports->reported($long), 'cut to its column, as it was kept');
    }

    public function testAReferenceIsRecordedOnce(): void
    {
        $reports = $this->reports();
        $reference = $this->reference('Re-9');
        $this->inTransaction(static fn() => $reports->record(new TaxRefundReport($reference, 7, new \DateTimeImmutable('2026-12-20 10:00:00 UTC'))));
        $this->forget();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->inTransaction(static fn() => $reports->record(new TaxRefundReport(mb_strtoupper($reference), 8, new \DateTimeImmutable('2026-12-20 11:00:00 UTC'))));
    }

    private function reference(string $name): string
    {
        if ($this->run === '') {
            $this->run = bin2hex(random_bytes(4));
        }

        return self::PREFIX . $this->run . '-' . $name;
    }
}

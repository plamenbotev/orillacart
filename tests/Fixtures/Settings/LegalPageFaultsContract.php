<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\LegalPageFault;
use OrillaCart\Settings\Domain\LegalPageFaults;
use OrillaCart\Settings\Domain\LegalPart;
use PHPUnit\Framework\TestCase;

/**
 * What everyone who judges the legal pages says, the site's and the tests' alike: a page in use, one buyers cannot
 * read (private, or asking for a password) or WordPress's sample is wrong for any part, one without the form only for the page to withdraw on.
 */
abstract class LegalPageFaultsContract extends TestCase
{
    abstract protected function faults(): LegalPageFaults;

    abstract protected function pageInUse(): int;

    abstract protected function samplePage(): int;

    /**
     * Pages buyers cannot read: each way the site has of keeping a page from its visitors for good.
     *
     * @return non-empty-list<int>
     */
    abstract protected function closedPages(): array;

    abstract protected function pageWithForm(): int;

    abstract protected function pageWithoutForm(): int;

    public function testAPageInUseOrASampleIsWrongForAnyPart(): void
    {
        $used = $this->pageInUse();
        $sample = $this->samplePage();
        foreach (LegalPart::cases() as $part) {
            self::assertSame(LegalPageFault::InUse, $this->faults()->of($part, $used), $part->value);
            self::assertSame(LegalPageFault::Sample, $this->faults()->of($part, $sample), $part->value);
        }
    }

    public function testAPageBuyersCannotReadIsWrongForAnyPart(): void
    {
        foreach ($this->closedPages() as $closed) {
            foreach (LegalPart::cases() as $part) {
                self::assertSame(LegalPageFault::Closed, $this->faults()->of($part, $closed), $part->value);
            }
        }
    }

    public function testOnlyThePageToWithdrawOnNeedsTheForm(): void
    {
        $with = $this->pageWithForm();
        $without = $this->pageWithoutForm();

        self::assertNull($this->faults()->of(LegalPart::WithdrawalForm, $with));
        self::assertSame(LegalPageFault::NoForm, $this->faults()->of(LegalPart::WithdrawalForm, $without));
        self::assertNull($this->faults()->of(LegalPart::Terms, $without));
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Domain\LegalPageFaults;
use OrillaCart\Tests\Fixtures\Settings\InMemoryLegalPageFaults;
use OrillaCart\Tests\Fixtures\Settings\LegalPageFaultsContract;

/** The tests' judge of legal pages, to the same contract as the site's (ChosenLegalPagesTest). */
final class InMemoryLegalPageFaultsTest extends LegalPageFaultsContract
{
    private InMemoryLegalPageFaults $faults;

    protected function setUp(): void
    {
        $this->faults = new InMemoryLegalPageFaults();
    }

    protected function faults(): LegalPageFaults
    {
        return $this->faults;
    }

    protected function pageInUse(): int
    {
        $this->faults->inUse = [1];

        return 1;
    }

    protected function samplePage(): int
    {
        $this->faults->samples = [2];

        return 2;
    }

    protected function closedPages(): array
    {
        $this->faults->closed = [5, 6];

        return [5, 6];
    }

    protected function pageWithForm(): int
    {
        return 3;
    }

    protected function pageWithoutForm(): int
    {
        $this->faults->withoutForm = [4];

        return 4;
    }
}

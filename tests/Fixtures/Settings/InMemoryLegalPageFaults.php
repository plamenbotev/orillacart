<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\LegalPageFault;
use OrillaCart\Settings\Domain\LegalPageFaults;
use OrillaCart\Settings\Domain\LegalPart;

/** What the tests say is wrong with a page; every other page is as it should be. */
final class InMemoryLegalPageFaults implements LegalPageFaults
{
    /** @var list<int> pages the site uses for something else */
    public array $inUse = [];
    /** @var list<int> pages that are private or ask for a password */
    public array $closed = [];
    /** @var list<int> WordPress's sample page */
    public array $samples = [];
    /** @var list<int> pages without the form to withdraw */
    public array $withoutForm = [];

    public function of(LegalPart $part, int $page): ?LegalPageFault
    {
        return match (true) {
            \in_array($page, $this->inUse, true) => LegalPageFault::InUse,
            \in_array($page, $this->closed, true) => LegalPageFault::Closed,
            \in_array($page, $this->samples, true) => LegalPageFault::Sample,
            $part === LegalPart::WithdrawalForm && \in_array($page, $this->withoutForm, true) => LegalPageFault::NoForm,
            default => null,
        };
    }
}

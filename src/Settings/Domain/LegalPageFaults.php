<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Domain;

/** Whether a page can be the one the law asks for: the storefront knows what the site's pages hold. */
interface LegalPageFaults
{
    /** What is wrong with the page for the part; null when nothing is. */
    public function of(LegalPart $part, int $page): ?LegalPageFault;
}

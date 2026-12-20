<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Invoicing\Application\InvoiceLinks;
use OrillaCart\Tests\Fixtures\Invoicing\InvoiceLinksContract;

/** The site's side, as config/services.php wires it, to the same contract as the tests' (FakeInvoiceLinksTest). */
final class WordPressInvoiceLinksTest extends InvoiceLinksContract
{
    protected function links(): InvoiceLinks
    {
        return SiteWiring::get(InvoiceLinks::class);
    }
}

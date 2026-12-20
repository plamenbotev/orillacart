<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Invoicing;

use OrillaCart\Invoicing\Application\InvoiceLinks;
use OrillaCart\Tests\Fixtures\Invoicing\FakeInvoiceLinks;
use OrillaCart\Tests\Fixtures\Invoicing\InvoiceLinksContract;

/** The tests' side, to the same contract as the site's (WordPressInvoiceLinksTest). */
final class FakeInvoiceLinksTest extends InvoiceLinksContract
{
    protected function links(): InvoiceLinks
    {
        return new FakeInvoiceLinks();
    }
}

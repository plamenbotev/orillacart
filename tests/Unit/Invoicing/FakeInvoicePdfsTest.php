<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Invoicing;

use OrillaCart\Invoicing\Application\InvoicePdfs;
use OrillaCart\Tests\Fixtures\Invoicing\FakeInvoicePdfs;
use OrillaCart\Tests\Fixtures\Invoicing\InvoicePdfsContract;

/** The tests' printer, to the same contract as the site's (DompdfInvoicePdfsTest). */
final class FakeInvoicePdfsTest extends InvoicePdfsContract
{
    protected function pdfs(): InvoicePdfs
    {
        return new FakeInvoicePdfs();
    }
}

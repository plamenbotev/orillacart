<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Invoicing\Application\InvoicePdfs;
use OrillaCart\Tests\Fixtures\Invoicing\InvoicePdfsContract;

/** The site's printer as config/services.php wires it (dompdf, the theme's invoice page), to the same contract as the tests' (FakeInvoicePdfsTest). */
final class DompdfInvoicePdfsTest extends InvoicePdfsContract
{
    protected function pdfs(): InvoicePdfs
    {
        return SiteWiring::get(InvoicePdfs::class);
    }
}

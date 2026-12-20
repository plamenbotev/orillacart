<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use OrillaCart\Invoicing\Application\Dto\InvoiceDocument;
use OrillaCart\Invoicing\Application\InvoicePdfs;

/** Prints a stand-in PDF naming the document, whole from its header to its end-of-file mark, or fails when told to. */
final class FakeInvoicePdfs implements InvoicePdfs
{
    public bool $failing = false;

    public function pdf(InvoiceDocument $document): string
    {
        if ($this->failing) {
            throw new \RuntimeException('The printer is out of paper.');
        }

        // A whole file, as the site's: its header first, its end-of-file mark last.
        return "%PDF-1.7 {$document->invoice->number} for #{$document->order->number}\n%%EOF\n";
    }
}

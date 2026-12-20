<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use OrillaCart\Invoicing\Application\InvoiceLinks;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What every maker of the links to an invoice does, the site's and the tests' alike (PLAN 1160): the document's
 * number and key, each read back whole, on one page; the e-invoice is the same link asking for XML.
 */
abstract class InvoiceLinksContract extends TestCase
{
    abstract protected function links(): InvoiceLinks;

    public function testADocumentsLinkCarriesItsNumberAndKeyWhole(): void
    {
        $url = $this->links()->documentUrl('INV/2026 #1+', ReadLink::AWKWARD);

        ReadLink::assertCarries($url, 'orillacart_invoice', 'INV/2026 #1+');
        ReadLink::assertCarries($url, 'key', ReadLink::AWKWARD);
        self::assertArrayNotHasKey('format', ReadLink::query($url), 'the printable page');
    }

    public function testTheEInvoiceIsTheSameLinkAskingForXml(): void
    {
        $links = $this->links();
        $document = $links->documentUrl('INV/2026 #1+', ReadLink::AWKWARD);
        $xml = $links->xmlUrl('INV/2026 #1+', ReadLink::AWKWARD);

        self::assertSame(ReadLink::page($document), ReadLink::page($xml));
        self::assertSame(ReadLink::query($document) + ['format' => 'xml'], ReadLink::query($xml));
    }
}

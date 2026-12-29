<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Invoicing\Application\Dto\InvoiceDocument;
use OrillaCart\Invoicing\Application\Dto\UpdateInvoiceSettings;
use OrillaCart\Invoicing\Application\InvoicePdfs;
use OrillaCart\Invoicing\Domain\InvoiceKind;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use PHPUnit\Framework\TestCase;

/**
 * What every printer of invoices does, the site's (dompdf) and the tests' alike (PLAN 1160): a document prints to a
 * whole PDF file, its header first and its end-of-file mark last, so what is mailed or downloaded opens.
 */
abstract class InvoicePdfsContract extends TestCase
{
    abstract protected function pdfs(): InvoicePdfs;

    public function testADocumentPrintsToAWholePdf(): void
    {
        $pdf = $this->pdfs()->pdf(self::paidInvoice());

        self::assertStringStartsWith('%PDF-1.', $pdf, 'its header first');
        self::assertMatchesRegularExpression('/%%EOF\s*$/', $pdf, 'its end-of-file mark last');
    }

    /** The invoice of an order paid at a test shop. */
    private static function paidInvoice(): InvoiceDocument
    {
        $shop = new TestShop('2026-12-20 10:00:00 UTC');
        $shop->content->add(20, 'E-book');
        $shop->products->save(20, new SaveProduct('8', 'virtual'));
        $room = $shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        TestStock::set($shop->stock, StockItemRef::product(20), new SetStockLevels([new SetStockLevel($room, 10)]));
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $shop->invoices->updateSettings(new UpdateInvoiceSettings('Lamps Ltd', "1 Vitosha Blvd\nSofia", 'BG123456789'));
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);
        $order = $shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'));
        $shop->orderPayments->markPaidByShop($order->number, '', 7);
        $document = $shop->invoices->latest($order->number, InvoiceKind::Invoice);
        self::assertNotNull($document);

        return $document;
    }
}

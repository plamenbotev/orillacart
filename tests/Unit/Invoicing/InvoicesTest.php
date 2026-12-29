<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Invoicing;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Invoicing\Application\Dto\InvoiceView;
use OrillaCart\Invoicing\Application\Dto\UpdateInvoiceSettings;
use OrillaCart\Invoicing\Domain\Event\CreditNoteIssued;
use OrillaCart\Invoicing\Domain\Event\InvoiceIssued;
use OrillaCart\Invoicing\Domain\InvoiceKind;
use OrillaCart\Invoicing\Domain\InvoiceNotFound;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailAttachment;
use OrillaCart\Notifications\Application\Dto\SendOrderEmail;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Platform\Pdf\DompdfInvoicePdfs;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use OrillaCart\Tests\Fixtures\Invoicing\FixedInvoiceFonts;
use PHPUnit\Framework\TestCase;

final class InvoicesTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop('2026-12-31 20:00:00 UTC');
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $room = $this->shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        TestStock::set($this->shop->stock, StockItemRef::product(20), new SetStockLevels([new SetStockLevel($room, 10)]));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('Lamps Ltd', "1 Vitosha Blvd\nSofia", 'BG123456789'));
    }

    public function testAnOrderGetsTheNextNumberOnceItIsPaidAndNotBefore(): void
    {
        $first = $this->place();
        $second = $this->place();
        self::assertSame([], $this->shop->invoices->ofOrder($first->number), 'not paid yet');

        $this->shop->orderPayments->markPaidByShop($second->number, '', 7);
        $this->shop->orderPayments->markPaidByShop($first->number, '', 7);
        $this->shop->orders->changeStatus($first->number, new ChangeOrderStatus('shipped'), 7);

        // 22:00 in Sofia on the last day of the year.
        self::assertSame(['INV-2026-00002'], self::numbers($this->shop->invoices->ofOrder($first->number)), 'once, in the order it was paid');
        self::assertSame(['INV-2026-00001'], self::numbers($this->shop->invoices->ofOrder($second->number)));

        $this->shop->clock->modify('+2 hours');
        $third = $this->place();
        $this->shop->orderPayments->markPaidByShop($third->number, '', 7);
        self::assertSame(['INV-2027-00001'], self::numbers($this->shop->invoices->ofOrder($third->number)), 'midnight in Sofia restarts the year');
    }

    public function testMoneyGivenBackGetsACreditNoteOfItsOwnSeries(): void
    {
        $told = $this->shop->announced(InvoiceIssued::class, CreditNoteIssued::class);
        $order = $this->place(2);
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);

        $this->shop->refunds->refund($order->number, new MakeRefund('8', [new RefundLine(0, 1)]), 7);
        self::assertSame([['invoice_issued', $order->number, 'INV-2026-00001'], ['credit_note_issued', $order->number, 'CN-2026-00001']], $told->getArrayCopy());

        $documents = $this->shop->invoices->ofOrder($order->number);
        self::assertSame(['INV-2026-00001', 'CN-2026-00001'], self::numbers($documents));
        $credit = $this->shop->invoices->document('CN-2026-00001', $this->shop->invoiceKeys->issue('CN-2026-00001'));
        self::assertSame(['credit_note', '8', 'INV-2026-00001', [['line' => 0, 'quantity' => 1]]], [$credit->invoice->kind, $credit->invoice->amount, $credit->corrects, $credit->lines]);
        self::assertSame('BG123456789', $credit->seller['vat_number']);
    }

    public function testADocumentKeepsTheSellerAsItWasAndOpensOnlyWithItsOwnWorkingKey(): void
    {
        $order = $this->place(2);
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $this->shop->refunds->refund($order->number, new MakeRefund('8', [new RefundLine(0, 1)]), 7);
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('Lamps Holding Ltd'));
        $key = $this->shop->invoiceKeys->issue('INV-2026-00001');

        $document = $this->shop->invoices->document('INV-2026-00001', $key);
        self::assertSame(['Lamps Ltd', '16'], [$document->seller['legal_name'], $document->invoice->amount]);
        self::assertSame("https://shop.test/?orillacart_invoice=INV-2026-00001&key={$key}", $document->invoice->url);

        $receipt = $this->shop->receipts->issue($order->number);
        self::assertStringNotContainsString($receipt, $document->invoice->url, 'an invoice link carries no key to its receipt');
        $other = $this->shop->invoiceKeys->issue('CN-2026-00001');
        $this->shop->clock->modify('+89 days');
        $this->shop->invoices->document('INV-2026-00001', $key);
        $this->shop->clock->modify('+1 day');
        foreach (['1-' . str_repeat('0', 32), $receipt, $other, $key] as $refused) {
            try {
                $this->shop->invoices->document('INV-2026-00001', $refused);
                self::fail("{$refused} opens no other document, its receipt's token none at all, and none once expired");
            } catch (InvoiceNotFound) {
            }
        }
    }

    public function testThePrintablePageShowsTheSellerTheBuyerAndTheTotal(): void
    {
        $order = $this->place(2);
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $key = $this->shop->invoiceKeys->issue('INV-2026-00001');

        $html = $this->shop->templates->render('invoices/document.html.twig', ['document' => $this->shop->invoices->document('INV-2026-00001', $key), 'locale' => 'en-US']);

        self::assertStringContainsString('<title>Invoice INV-2026-00001</title>', $html);
        self::assertStringContainsString('Lamps Ltd', $html);
        self::assertStringContainsString('BG123456789', $html);
        self::assertStringContainsString('Ada Lovelace', $html);
        self::assertStringContainsString('16.00 EUR', $html);
    }

    public function testTheCustomersEmailLinksTheInvoice(): void
    {
        $order = $this->place();
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);

        self::assertTrue($this->shop->emails->resend($order->number, new SendOrderEmail('order_processing'))->sent);

        $emails = $this->shop->mail->emails;
        self::assertStringContainsString('Invoice INV-2026-00001', $emails[\count($emails) - 1]->html);
    }

    public function testNumberingThatRunsOnAcrossYears(): void
    {
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings(invoicePrefix: 'F', yearly: false));
        $order = $this->place();
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);

        self::assertSame(['F00001'], self::numbers($this->shop->invoices->ofOrder($order->number)));
    }

    public function testInvoicesAndCreditNotesNeedPrefixesOfTheirOwn(): void
    {
        $this->expectException(RuleViolation::class);
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings(invoicePrefix: 'X-', creditNotePrefix: 'X-'));
    }

    /**
     * @param list<InvoiceView> $invoices
     *
     * @return list<string>
     */
    private static function numbers(array $invoices): array
    {
        return array_map(static fn(InvoiceView $invoice): string => $invoice->number, $invoices);
    }

    public function testThePaidOrdersEmailCarriesTheInvoiceAndTheRefundsItsCreditNote(): void
    {
        $order = $this->place(2);
        self::assertSame([], $this->lastCustomerEmail()->attachments, 'nothing to attach before it is paid');

        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        // Here jobs run as they are pushed, before the payment's transaction issued the invoice; the queue runs them after.
        self::assertTrue($this->shop->emails->resend($order->number, new SendOrderEmail('order_processing'))->sent);
        $paid = $this->lastCustomerEmail();
        self::assertSame('order_processing', $paid->kind);
        self::assertSame([['INV-2026-00001.pdf', "%PDF-1.7 INV-2026-00001 for #{$order->number}\n%%EOF\n"]], array_map(static fn(EmailAttachment $file): array => [$file->filename, $file->content], $paid->attachments));

        $this->shop->refunds->refund($order->number, new MakeRefund('8', [new RefundLine(0, 1)]), 7);
        self::assertSame(['CN-2026-00001.pdf'], array_map(static fn(EmailAttachment $file): string => $file->filename, $this->lastCustomerEmail()->attachments));
    }

    public function testEachRefundsEmailCarriesItsOwnCreditNote(): void
    {
        $order = $this->place(2);
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $this->shop->jobs->immediate = false;
        $sent = \count($this->shop->mail->emails);

        $this->shop->refunds->refund($order->number, new MakeRefund('8', [new RefundLine(0, 1)]), 7);
        $this->shop->refunds->refund($order->number, new MakeRefund('4'), 7);
        // Both emails go once both credit notes are issued, as a queue that ran late sends them.
        $this->shop->jobs->runAll();

        $refunds = array_values(array_filter(\array_slice($this->shop->mail->emails, $sent), static fn(Email $email): bool => $email->kind === 'order_refunded'));
        self::assertSame([['CN-2026-00001.pdf'], ['CN-2026-00002.pdf']], array_map(static fn(Email $email): array => array_map(static fn(EmailAttachment $file): string => $file->filename, $email->attachments), $refunds));
    }

    public function testTheShopTurnsTheAttachmentOffAndAFailedPrintSendsTheEmailWithout(): void
    {
        $order = $this->place();
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('Lamps Ltd', attachToEmails: false));
        self::assertTrue($this->shop->emails->resend($order->number, new SendOrderEmail('order_processing'))->sent);
        self::assertSame([], $this->lastCustomerEmail()->attachments);

        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('Lamps Ltd'));
        $this->shop->invoicePdfs->failing = true;
        self::assertTrue($this->shop->emails->resend($order->number, new SendOrderEmail('order_processing'))->sent);
        self::assertSame([], $this->lastCustomerEmail()->attachments);
        self::assertContains('out of paper', array_map(static fn(array $record): mixed => str_contains((string) json_encode($record['context']), 'out of paper') ? 'out of paper' : null, $this->shop->logger->records), 'logged');
    }

    public function testDompdfPrintsTheInvoicePageInEveryAlphabet(): void
    {
        $order = $this->place();
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('Лампи ООД'));
        $document = $this->shop->invoices->latest($order->number, InvoiceKind::Invoice);
        self::assertNotNull($document);

        $pdf = new DompdfInvoicePdfs($this->shop->templates, new PluginContext(\dirname(__DIR__, 3) . '/orillacart.php', 'test'), $this->shop->languages, new FixedInvoiceFonts())->pdf($document);

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertStringContainsString('DejaVu', $pdf, 'the font that prints Cyrillic is embedded');
    }

    public function testAPageWithChineseLettersPrintsInTheFontTheSiteNamedForThem(): void
    {
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('灯具有限公司'));
        $order = $this->place();
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $document = $this->shop->invoices->latest($order->number, InvoiceKind::Invoice);
        self::assertNotNull($document);
        $context = new PluginContext(\dirname(__DIR__, 3) . '/orillacart.php', 'test');

        $without = new FixedInvoiceFonts();
        new DompdfInvoicePdfs($this->shop->templates, $context, $this->shop->languages, $without)->pdf($document);
        self::assertSame([false], $without->printed, 'remembered for Site Health');

        // Any TrueType font stands in for a CJK one: what is under test is that the page asks for it.
        $font = \dirname(__DIR__, 3) . '/vendor/dompdf/dompdf/lib/fonts/DejaVuSansMono.ttf';
        $fonts = new FixedInvoiceFonts([['family' => 'Test CJK', 'normal' => $font, 'bold' => null]]);
        $pdf = new DompdfInvoicePdfs($this->shop->templates, $context, $this->shop->languages, $fonts)->pdf($document);

        self::assertSame([true], $fonts->printed);
        self::assertStringContainsString('DejaVuSansMono', $pdf, 'the font named for CJK letters is embedded');
    }

    public function testRightToLeftTextIsMarkedSoRunByRun(): void
    {
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('שלום בע"מ'));
        $order = $this->place();
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $document = $this->shop->invoices->latest($order->number, InvoiceKind::Invoice);
        self::assertNotNull($document);

        $html = $this->shop->templates->render('invoices/document.html.twig', ['document' => $document, 'locale' => 'he', 'pdf' => true]);

        self::assertStringContainsString('<strong><span dir="rtl">שלום בע&quot;מ</span></strong>', $html);
        self::assertStringNotContainsString('<span dir="rtl">Lamp', $html, 'left-to-right text stays as it is');
    }

    private function lastCustomerEmail(): Email
    {
        $emails = array_values(array_filter($this->shop->mail->emails, static fn(Email $email): bool => $email->to === 'ada@example.com'));
        self::assertNotSame([], $emails);

        return $emails[\count($emails) - 1];
    }

    private function place(int $quantity = 1): PlacedOrderView
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20, quantity: $quantity))->newToken);

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'));
    }
}

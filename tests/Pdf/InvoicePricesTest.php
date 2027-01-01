<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Pdf;

use OrillaCart\Invoicing\Domain\InvoiceKind;
use OrillaCart\Platform\Pdf\DompdfInvoicePdfs;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Tests\Fixtures\Invoicing\FixedInvoiceFonts;
use OrillaCart\Tests\Fixtures\Invoicing\PlacesInvoiceOrders;
use PHPUnit\Framework\TestCase;

/** Run separately with Poppler's pdftotext. Keep the two samples for a visual check of the columns. */
final class InvoicePricesTest extends TestCase
{
    use PlacesInvoiceOrders;

    public function testHalfForintsSurviveTheSwitchToWholeForintsBeforePayment(): void
    {
        $order = $this->placed('HUF', null, '10.50', '19.50', '0');
        $this->price('HUF', 0);
        $this->checkInvoice($order, 'fractional', '10.50', '19.50', '30.00');
    }

    public function testAnOrderInWholeForintsPrintsWithoutDecimals(): void
    {
        $order = $this->placed('HUF', 0, '10', '20', '0');
        $this->checkInvoice($order, 'whole', '10', '20', '30');
    }

    private function checkInvoice(int $order, string $sample, string $lamp, string $book, string $total): void
    {
        $this->shop->orderPayments->markPaidByShop($order, '', 7);
        $document = $this->shop->invoices->latest($order, InvoiceKind::Invoice);
        self::assertNotNull($document);
        $root = \dirname(__DIR__, 2);
        $printer = new DompdfInvoicePdfs($this->shop->templates, new PluginContext($root . '/orillacart.php', 'test'), $this->shop->languages, new FixedInvoiceFonts());
        $html = $this->shop->templates->render('invoices/document.html.twig', ['document' => $document, 'locale' => 'en-US']);
        $folder = $root . '/var/phpunit';
        if (!is_dir($folder)) {
            self::assertTrue(mkdir($folder, 0o700, true));
        }
        $base = "{$folder}/invoice-huf-{$sample}";
        $pdf = $printer->pdf($document);
        self::assertSame(\strlen($html), file_put_contents("{$base}.html", $html));
        self::assertSame(\strlen($pdf), file_put_contents("{$base}.pdf", $pdf));

        exec('pdftotext -layout -nopgbrk ' . escapeshellarg("{$base}.pdf") . ' -', $lines, $status);
        self::assertSame(0, $status, 'Install Poppler and put pdftotext on the PATH.');
        $printed = array_map(self::words(...), $lines);
        $rows = [];
        foreach (\Dom\HTMLDocument::createFromString($html)->querySelectorAll('tbody tr, tfoot tr.total') as $row) {
            $cells = [];
            foreach ($row->children as $cell) {
                $cells[] = self::words($cell->textContent ?? '');
            }
            $rows[] = implode(' ', $cells);
        }

        // Check the unit price and line total separately. The subtotal alone also says 30 in both orders.
        foreach (["Lamp 1 {$lamp} HUF {$lamp} HUF", "Book 1 {$book} HUF {$book} HUF", "Total {$total} HUF"] as $expected) {
            self::assertContains($expected, $printed, 'Printed PDF');
            self::assertContains($expected, $rows, 'Invoice page');
        }
    }

    private static function words(string $line): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $line));
    }
}

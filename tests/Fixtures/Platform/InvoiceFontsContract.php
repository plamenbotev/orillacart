<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Platform;

use OrillaCart\Platform\Pdf\InvoiceFonts;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * What the fonts invoices print Chinese, Japanese and Korean letters in are, as the site names them and as a test
 * does (PLAN 1160): only TrueType files that are there, under a family name of plain characters, in the order named,
 * by their real path, bold optional; and since when a page with such letters printed without one, kept from the first
 * such page until one printed with a font.
 */
abstract class InvoiceFontsContract extends TestCase
{
    /** @param list<mixed> $named what the site names, as it names it */
    abstract protected function fonts(array $named, ClockInterface $clock): InvoiceFonts;

    public function testOnlyTrueTypeFilesThatAreThereUnderAPlainFamilyName(): void
    {
        $regular = \dirname(__DIR__, 3) . '/vendor/dompdf/dompdf/lib/fonts/DejaVuSansMono.ttf';
        $bold = \dirname(__DIR__, 3) . '/vendor/dompdf/dompdf/lib/fonts/../fonts/DejaVuSansMono-Bold.ttf';
        $fonts = $this->fonts([
            ['family' => 'Noto Sans SC', 'normal' => $regular, 'bold' => $bold],
            ['family' => 'Not there', 'normal' => \dirname($regular) . '/NoSuchFont.ttf'],
            ['family' => 'Metrics', 'normal' => \dirname($regular) . '/DejaVuSansMono.ufm'],
            ['family' => 'Bad "family"; }', 'normal' => $regular],
            ['family' => "Noto Sans\n", 'normal' => $regular],
            'Noto Serif',
            ['family' => 'Plain', 'normal' => $regular, 'bold' => \dirname($regular) . '/NoSuchFont-Bold.ttf'],
        ], new MockClock());

        self::assertSame([
            ['family' => 'Noto Sans SC', 'normal' => realpath($regular), 'bold' => realpath($bold)],
            ['family' => 'Plain', 'normal' => realpath($regular), 'bold' => null],
        ], $fonts->cjk());
        self::assertSame([], $this->fonts([], new MockClock())->cjk(), 'none named');
    }

    public function testAPageWithoutAFontIsRememberedFromTheFirstUntilOnePrintsWithOne(): void
    {
        $clock = new MockClock('2026-12-20 12:00:00 Europe/Sofia');
        $fonts = $this->fonts([], $clock);
        self::assertNull($fonts->missingSince());

        $fonts->printedCjk(false);
        $clock->sleep(3600);
        $fonts->printedCjk(false);
        self::assertSame('2026-12-20T10:00:00+00:00', $fonts->missingSince(), 'the first, in UTC');

        $fonts->printedCjk(true);
        self::assertNull($fonts->missingSince(), 'cleared by a page printed with a font');
    }
}

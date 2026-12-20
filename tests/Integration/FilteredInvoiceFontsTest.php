<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Pdf\FilteredInvoiceFonts;
use OrillaCart\Platform\Pdf\InvoiceFonts;
use OrillaCart\Tests\Fixtures\Platform\InvoiceFontsContract;
use Psr\Clock\ClockInterface;

/** The fonts the site names with its filter, to the same contract as the tests' (FixedInvoiceFontsTest). */
final class FilteredInvoiceFontsTest extends InvoiceFontsContract
{
    /** Where the site keeps since when a page printed without a font. */
    private const string MISSING = 'orillacart_invoice_cjk_without_font';

    private mixed $before = false;
    private ?\Closure $named = null;

    protected function setUp(): void
    {
        $this->before = get_option(self::MISSING);
        delete_option(self::MISSING);
    }

    protected function tearDown(): void
    {
        if ($this->named !== null) {
            remove_filter(FilteredInvoiceFonts::FILTER, $this->named);
        }
        delete_option(self::MISSING);
        if ($this->before !== false) {
            update_option(self::MISSING, $this->before, false);
        }
    }

    protected function fonts(array $named, ClockInterface $clock): InvoiceFonts
    {
        if ($this->named !== null) {
            remove_filter(FilteredInvoiceFonts::FILTER, $this->named);
        }
        $this->named = static fn(): array => $named;
        add_filter(FilteredInvoiceFonts::FILTER, $this->named);

        return new FilteredInvoiceFonts($clock);
    }
}

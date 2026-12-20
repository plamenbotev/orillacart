<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Platform\Pdf\InvoiceFonts;
use OrillaCart\Tests\Fixtures\Invoicing\FixedInvoiceFonts;
use OrillaCart\Tests\Fixtures\Platform\InvoiceFontsContract;
use Psr\Clock\ClockInterface;

/** The fonts a test names, to the same contract as the site's (FilteredInvoiceFontsTest). */
final class FixedInvoiceFontsTest extends InvoiceFontsContract
{
    protected function fonts(array $named, ClockInterface $clock): InvoiceFonts
    {
        return new FixedInvoiceFonts($named, $clock);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use OrillaCart\Platform\Pdf\FilteredInvoiceFonts;
use OrillaCart\Platform\Pdf\InvoiceFonts;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * The CJK fonts a test names, kept as the site keeps those it names (FilteredInvoiceFonts::kept()), and what the
 * printer told of them, remembered as the site remembers it: since the first page without a font, until one with.
 */
final class FixedInvoiceFonts implements InvoiceFonts
{
    /** @var list<bool> each page with CJK letters: whether it had a font for them */
    public array $printed = [];
    private ?string $missingSince = null;

    /**
     * @param list<mixed> $fonts as a site names them
     */
    public function __construct(
        public array $fonts = [],
        private readonly ClockInterface $clock = new MockClock('2026-10-30 00:00:00 UTC'),
    ) {}

    public function cjk(): array
    {
        return FilteredInvoiceFonts::kept($this->fonts);
    }

    public function printedCjk(bool $withFont): void
    {
        $this->printed[] = $withFont;
        if (!$withFont && $this->missingSince === null) {
            $this->missingSince = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
        } elseif ($withFont) {
            $this->missingSince = null;
        }
    }

    public function missingSince(): ?string
    {
        return $this->missingSince;
    }
}

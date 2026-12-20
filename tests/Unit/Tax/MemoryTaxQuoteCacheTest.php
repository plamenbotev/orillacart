<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Application\TaxQuoteCache;
use OrillaCart\Tests\Fixtures\Tax\MemoryTaxQuoteCache;
use OrillaCart\Tests\Fixtures\Tax\TaxQuoteCacheContract;
use Symfony\Component\Clock\MockClock;

/** Tax services' answers kept in memory, to the same contract as the site's (TransientTaxQuoteCacheTest). */
final class MemoryTaxQuoteCacheTest extends TaxQuoteCacheContract
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-20 10:00:00 UTC');
    }

    protected function cache(): TaxQuoteCache
    {
        return new MemoryTaxQuoteCache($this->clock);
    }

    protected function wait(int $seconds): void
    {
        $this->clock->sleep($seconds);
    }
}

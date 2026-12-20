<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Application\TaxQuoteCache;
use OrillaCart\Tests\Fixtures\Tax\TaxQuoteCacheContract;

/** Tax services' answers in WordPress's transients, to the same contract as the tests' (MemoryTaxQuoteCacheTest). */
final class TransientTaxQuoteCacheTest extends TaxQuoteCacheContract
{
    protected function tearDown(): void
    {
        foreach ($this->keys as $key) {
            delete_transient('orillacart_tax_' . hash('sha256', $key));
        }
    }

    protected function cache(): TaxQuoteCache
    {
        return SiteWiring::get(TaxQuoteCache::class);
    }

    protected function wait(int $seconds): void
    {
        sleep($seconds);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Shipping\Application\RateCache;
use OrillaCart\Shipping\Infrastructure\WordPress\TransientRateCache;
use OrillaCart\Tests\Fixtures\Shipping\RateCacheContract;

/** The shipping answers as the site keeps them, to the same contract as the tests' (MemoryRateCacheTest). */
final class TransientRateCacheTest extends RateCacheContract
{
    protected function tearDown(): void
    {
        foreach ([self::KEY . str_repeat('dhl|BG|1000|2.5kg|', 20), self::KEY . str_repeat('dhl|BG|1000|2.5kg|', 20) . 'x', self::KEY . 'forever'] as $key) {
            delete_transient('orillacart_shipping_' . hash('sha256', $key));
        }
    }

    protected function cache(): RateCache
    {
        return new TransientRateCache();
    }
}

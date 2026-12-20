<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shipping;

use OrillaCart\Shipping\Application\RateCache;
use OrillaCart\Tests\Fixtures\Shipping\MemoryRateCache;
use OrillaCart\Tests\Fixtures\Shipping\RateCacheContract;

/** The tests' kept shipping answers, to the same contract as the site's (TransientRateCacheTest). */
final class MemoryRateCacheTest extends RateCacheContract
{
    protected function cache(): RateCache
    {
        return new MemoryRateCache();
    }
}

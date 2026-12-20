<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http;

use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use OrillaCart\Tests\Fixtures\Shared\RateLimiterContract;

/** The tests' count of tries, to the same contract as the site's (TransientRateLimiterTest). */
final class CountingRateLimiterTest extends RateLimiterContract
{
    protected function limiter(): RateLimiter
    {
        return new CountingRateLimiter();
    }
}

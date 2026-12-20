<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Platform\WordPress\Security\TransientRateLimiter;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\RateLimiter;

/**
 * Counts hits by guard and caller as the site does (RateLimiterContract): a caller's network counted as one, the
 * shop's own guards held to the shop's limits, a test's limit of a guard before both; guards without any are not
 * limited.
 */
final class CountingRateLimiter implements RateLimiter
{
    /** @var array<string, int> hits by "guard|caller" */
    public array $hits = [];
    /** @var array<string, int> how many each guard allows, as a site's filter of the limits would */
    public array $limits = [];

    public function hit(string $guard, string $caller, ?array $limit = null): ?int
    {
        $key = $guard . '|' . CallerKeys::network($caller);
        $this->hits[$key] = ($this->hits[$key] ?? 0) + 1;
        $most = $this->limits[$guard] ?? TransientRateLimiter::limits()[$guard][0] ?? $limit[0] ?? null;

        return $most !== null && $this->hits[$key] > $most ? 60 : null;
    }
}

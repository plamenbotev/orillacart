<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Limit;

/**
 * How often something may be done (Registry::rateLimit()), counted by Limits::hit(). The site may set another number with
 * the filter orillacart_rate_limits, under "addon:" and this name. Since version 42.
 */
final readonly class RateLimit
{
    /** @param string $name unique in the shop, so start it with the add-on's: lowercase letters, digits and underscores, up to 40 */
    public function __construct(
        public string $name,
        public int $times,
        public int $seconds,
    ) {
        if ($times < 1 || $seconds < 1) {
            throw new \InvalidArgumentException(\sprintf('The limit "%s" allows at least one in at least one second.', $name));
        }
    }
}

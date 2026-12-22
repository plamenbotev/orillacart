<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\Scripting;

use Psr\Clock\ClockInterface;

/**
 * The clock the scripts read: this moment in the shop's timezone. PHP's own is UTC under WordPress, and
 * `time.today()` at one in the morning in Sofia is not yesterday.
 */
final readonly class ShopTimeClock implements ClockInterface
{
    /** @param \DateTimeZone|null $zone the shop's; null for the site's own, as its settings say it at each reading */
    public function __construct(private ClockInterface $clock, private ?\DateTimeZone $zone = null) {}

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone($this->zone ?? wp_timezone());
    }
}

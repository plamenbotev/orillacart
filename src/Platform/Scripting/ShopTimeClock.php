<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Scripting;

use OrillaCart\Settings\Application\ShopCalendar;
use Psr\Clock\ClockInterface;

/**
 * The clock the scripts read: this moment in the shop's timezone. PHP's own is UTC under WordPress, and
 * `time.today()` at one in the morning in Sofia is not yesterday.
 */
final readonly class ShopTimeClock implements ClockInterface
{
    public function __construct(private ClockInterface $clock, private ShopCalendar $calendar) {}

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone($this->calendar->timezone());
    }
}

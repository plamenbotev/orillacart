<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Scheduling;

use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\WordPress\ScheduledTask;
use Psr\Clock\ClockInterface;

/**
 * Daily: removes the plugin's claims in the site's options that ran out (a yes spent, an agent's key or signature),
 * which a new claim of the same kind would otherwise be the only one to clear. At most AT_MOST a day; a new claim
 * still clears its own kind whole.
 */
final readonly class ForgetRunOutClaims implements ScheduledTask
{
    public const int AT_MOST = 10_000;

    public function __construct(
        private KeptClaims $claims,
        private ClockInterface $clock,
    ) {}

    public static function hook(): string
    {
        return 'orillacart_forget_run_out_claims';
    }

    public static function recurrence(): string
    {
        return 'daily';
    }

    public function run(): void
    {
        $this->claims->forgetRunOut($this->clock->now()->getTimestamp(), self::AT_MOST);
    }
}

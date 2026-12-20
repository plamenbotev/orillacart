<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Scheduling;

use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\WordPress\ScheduledTask;
use Psr\Clock\ClockInterface;

/**
 * Hourly: removes the plugin's claims in the site's options that ran out (a yes spent, an agent's key or signature),
 * at most AT_MOST each time. The one that clears them (PLAN 1223): a claim takes the place of its own key's claim
 * that ran out, and clears no other, since clearing them before each claim deadlocked two claims made at once. A
 * busy shop, the one that makes many claims, runs WordPress's schedule often.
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
        return 'hourly';
    }

    public function run(): void
    {
        $this->claims->forgetRunOut($this->clock->now()->getTimestamp(), self::AT_MOST);
    }
}

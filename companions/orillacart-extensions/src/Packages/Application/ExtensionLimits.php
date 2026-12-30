<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Limit\RateLimit;
use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;

/**
 * How often extensions may do what costs the shop or others something (design 74). A site changes each with the filter
 * orillacart_rate_limits, under "addon:" and its name.
 */
final class ExtensionLimits
{
    public static function register(Registry $registry): void
    {
        foreach ([
            // Each extension's public routes that change something, per caller: what a firewall cannot tell from use,
            // codes tried one after another, the extension's email and HTTP allowance spent by one visitor. Its reads and
            // signed-in callers are not counted, as the shop's own are not. 1200 is two a second for ten minutes, as many
            // as a payment provider's webhooks may send: services post to routes too.
            [ScriptedRoutes::GUARD_PUBLIC, 1200, ScriptedRoutes::LIMIT_SECONDS],
            // A route's own, by the number it declares.
            [ScriptedRoutes::GUARD_ROUTE, 1200, ScriptedRoutes::LIMIT_SECONDS],
            // The errors of an extension's frames kept among its runs, of all its visitors together.
            [FrameErrors::GUARD, FrameErrors::AN_HOUR, 3600],
        ] as [$name, $times, $seconds]) {
            $registry->rateLimit(new RateLimit($name, $times, $seconds));
        }
        // What one extension's scripts send out in an hour, all their runs together, and the visitors' shares of it. Jobs
        // pushed: a job that pushes itself, or a public route that pushes, stops here; high enough for a job per order in
        // a shop's busiest hour.
        foreach ([HourlyQuota::EMAILS => 50, HourlyQuota::HTTP => 500, HourlyQuota::JOBS => 10000, HourlyQuota::EVENTS => 10000, HourlyQuota::ORDERS => 500, HourlyQuota::COUPONS => 500] as $name => $times) {
            foreach (['' => 100, HourlyQuota::ALL_VISITORS => 80, HourlyQuota::A_PAYER => 50, HourlyQuota::A_VISITOR => 20] as $share => $percent) {
                $registry->rateLimit(new RateLimit($name . $share, intdiv($times * $percent, 100), 3600));
            }
        }
    }
}

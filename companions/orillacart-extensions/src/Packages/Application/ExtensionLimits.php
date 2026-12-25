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
            // An anonymous caller's failures of an extension counted towards stopping it: one an hour each.
            [PackageService::FAILURES_GUARD, 1, 3600],
            // The errors of an extension's frames kept among its runs, of all its visitors together.
            [FrameErrors::GUARD, FrameErrors::AN_HOUR, 3600],
            // What one extension's scripts send out, all their runs together.
            [HourlyQuota::EMAILS, 50, 3600],
            [HourlyQuota::HTTP, 500, 3600],
            // Jobs pushed: a job that pushes itself, or a public route that pushes, stops here; high enough for a job per
            // order in a shop's busiest hour.
            [HourlyQuota::JOBS, 10000, 3600],
            [HourlyQuota::ORDERS, 500, 3600],
        ] as [$name, $times, $seconds]) {
            $registry->rateLimit(new RateLimit($name, $times, $seconds));
        }
    }
}

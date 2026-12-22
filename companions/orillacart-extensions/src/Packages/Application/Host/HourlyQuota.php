<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Limit\Limits;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Domain\LimitReached;

/**
 * What an extension may do in an hour across all its runs, where a run's own budget is not enough: a public
 * route that sends mail would otherwise relay it for anyone. Counted per extension by the shop's rate limiter
 * (ExtensionLimits: `extension_emails`, 50 an hour, `extension_http`, 500 an hour, `extension_jobs`, 10 000 an hour, and
 * `extension_orders`, 500 orders placed an hour, each of which holds stock; changed with orillacart_rate_limits).
 * Over the cap the run stops (LimitReached, which the script cannot catch and go on past) as `unavailable`, as a
 * provider down for a while, with `retry_after`.
 */
final readonly class HourlyQuota
{
    public const string EMAILS = 'extension_emails';
    public const string HTTP = 'extension_http';
    public const string JOBS = 'extension_jobs';
    public const string ORDERS = 'extension_orders';

    public function __construct(private Limits $limits) {}

    /** Counts one more of the guard for the run's extension; fails the call when the hour's cap is reached. */
    public function take(Context $c, string $guard, string $what): void
    {
        $wait = $this->limits->hit($guard, 'extension:' . $c->grant->extension);
        if ($wait !== null) {
            throw new LimitReached(\sprintf('The extension made its %s for this hour; try again in %d minutes', $what, max(1, (int) ceil($wait / 60))), ['retry_after' => $wait]);
        }
    }
}

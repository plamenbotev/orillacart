<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Limit\Limits;
use OrillaCartExtensions\Packages\Application\WhoAsks;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Domain\LimitReached;

/**
 * What an extension may do in an hour across all its runs, where a run's own budget is not enough: a public
 * route that sends mail would otherwise relay it for anyone. Counted per extension by the shop's rate limiter
 * (ExtensionLimits: `extension_emails`, 50 an hour, `extension_http`, 500 an hour, `extension_jobs`, 10 000 an hour, `extension_events`, 10 000 an hour, and
 * `extension_orders`, 500 orders placed an hour, each of which holds stock, and `extension_coupons`, 500 made an hour; changed with orillacart_rate_limits).
 * Over the cap the run stops (LimitReached, which the script cannot catch and go on past) as `unavailable`, as a
 * provider down for a while, with `retry_after`.
 *
 * A visitor's or a customer's requests spend a fifth of it at most, and those of all of them together four fifths: so
 * no one uses it up for the others, and what the shop does itself (a job, a shipment booked, staff at work) has some
 * left. What a payment gateway does is held to half of it for one caller instead, and to no share of all: a payment
 * provider tells of every payment from the same few addresses, and an order is paid though the pages spent theirs.
 */
final readonly class HourlyQuota
{
    public const string EMAILS = 'extension_emails';
    public const string HTTP = 'extension_http';
    public const string JOBS = 'extension_jobs';
    public const string EVENTS = 'extension_events';
    public const string ORDERS = 'extension_orders';
    public const string COUPONS = 'extension_coupons';

    /** Added to a guard's name: one visitor's share of it, that of all visitors together, and one caller's of a payment gateway. */
    public const string A_VISITOR = '_visitor';
    public const string ALL_VISITORS = '_visitors';
    public const string A_PAYER = '_payer';

    public function __construct(private Limits $limits, private WhoAsks $asks) {}

    /** Counts one more of the guard for the run's extension; fails the call when the hour's cap is reached. */
    public function take(Context $c, string $guard, string $what): void
    {
        $extension = 'extension:' . $c->grant->extension;
        $visitor = $this->asks->visitor();
        if ($visitor !== null) {
            // The shares first: what they refuse is not counted against the extension's hour.
            $wait = $this->limits->hit($guard . ($c->takesPayment ? self::A_PAYER : self::A_VISITOR), $extension . '|' . $visitor);
            if ($wait !== null) {
                throw new LimitReached(\sprintf('One visitor had the extension make their share of its %s for this hour; they may again in %d minutes', $what, self::minutes($wait)), ['retry_after' => $wait, 'too_many' => true]);
            }
        }
        $wait = ($visitor === null || $c->takesPayment ? null : $this->limits->hit($guard . self::ALL_VISITORS, $extension)) ?? $this->limits->hit($guard, $extension);
        if ($wait !== null) {
            throw new LimitReached(\sprintf('The extension made its %s for this hour; try again in %d minutes', $what, self::minutes($wait)), ['retry_after' => $wait]);
        }
    }

    private static function minutes(int $seconds): int
    {
        return max(1, (int) ceil($seconds / 60));
    }
}

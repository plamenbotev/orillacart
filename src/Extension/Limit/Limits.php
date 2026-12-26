<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Limit;

/**
 * Counts what is done, so nobody tries codes, sends mail or fills a form without end (Registry::limits()). The count is
 * kept even when the change it stands before is undone. Since version 42.
 *
 *     $wait = $limits->hit('bookings_code', $limits->visitor());
 *     if ($wait !== null) {
 *         throw new Refused(429, 'That was a lot at once. Wait a little, then try again.');
 *     }
 */
interface Limits
{
    /**
     * Counts one more and says whether it is within the limit.
     *
     * @param string   $limit the name it was registered by (RateLimit)
     * @param string   $of    whom or what it counts for: visitor(), "booking:7", an email address. Each has a count of its own
     * @param int|null $times how many this one may, where that is not the limit's own number
     *
     * @return int|null null when allowed; otherwise the seconds until it is again
     *
     * @throws \LogicException for a limit no active add-on registered
     */
    public function hit(string $limit, string $of, ?int $times = null): ?int;

    /**
     * Who sends this request, as the shop's own limits count callers: an account by itself, a visitor by address, an
     * IPv6 network as one, and the visitor's own address behind a proxy the site trusts. It is a key that tells two of
     * them apart and gives nobody's address.
     */
    public function visitor(): string;

    /**
     * The network this request comes from, for a limit on what one customer of a provider could fill with the many
     * addresses they are given: an IPv4 /24, an IPv6 /48, signed in or not. A key too, that gives no address. Since
     * version 53.
     */
    public function network(): string;
}

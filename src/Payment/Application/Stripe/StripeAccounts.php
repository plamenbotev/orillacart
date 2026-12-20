<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Stripe;

/**
 * Which Stripe account each secret key the shop used is of, as Stripe answered (GET /v1/account), so it is asked
 * once per key (PLAN 1125). Kept by a digest of the key, never the key itself.
 */
interface StripeAccounts
{
    /** The account id ("acct_…") the key of the digest is of, null when Stripe was not asked yet. */
    public function known(string $keyDigest): ?string;

    public function keep(string $keyDigest, string $accountId): void;
}

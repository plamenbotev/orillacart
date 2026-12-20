<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Infrastructure\Stripe;

use OrillaCart\Payment\Application\Stripe\StripeAccounts;

/**
 * The Stripe accounts of the keys the shop used, in one option not loaded with every page: a few entries, the
 * newest last, so keys used long ago drop off.
 */
final readonly class WordPressStripeAccounts implements StripeAccounts
{
    private const string OPTION = 'orillacart_stripe_accounts';
    private const int KEPT = 20;

    public function known(string $keyDigest): ?string
    {
        $account = self::all()[$keyDigest] ?? null;

        return \is_string($account) ? $account : null;
    }

    public function keep(string $keyDigest, string $accountId): void
    {
        $all = self::all();
        unset($all[$keyDigest]);
        $all[$keyDigest] = $accountId;
        update_option(self::OPTION, \array_slice($all, -self::KEPT, null, true), false);
    }

    /** @return array<string, mixed> */
    private static function all(): array
    {
        $all = get_option(self::OPTION, []);

        return \is_array($all) ? array_filter($all, \is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }
}

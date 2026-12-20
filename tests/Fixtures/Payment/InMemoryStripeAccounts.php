<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Stripe\StripeAccounts;

final class InMemoryStripeAccounts implements StripeAccounts
{
    /** @var array<string, string> by the key's digest */
    public array $accounts = [];

    public function known(string $keyDigest): ?string
    {
        return $this->accounts[$keyDigest] ?? null;
    }

    public function keep(string $keyDigest, string $accountId): void
    {
        $this->accounts[$keyDigest] = $accountId;
    }
}

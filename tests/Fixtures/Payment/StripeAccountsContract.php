<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Stripe\StripeAccounts;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the Stripe accounts the shop's keys are of does, the site's and the tests' alike (PLAN
 * 1160): an account is known by its key's digest, a newer answer replaces an older one, and only the twenty keys
 * kept last are remembered.
 */
abstract class StripeAccountsContract extends TestCase
{
    abstract protected function accounts(): StripeAccounts;

    public function testAnAccountIsKnownByItsKeysDigest(): void
    {
        $accounts = $this->accounts();
        self::assertNull($accounts->known('digest-1160-a'), 'Stripe not asked yet');

        $accounts->keep('digest-1160-a', 'acct_1160A');
        $accounts->keep('digest-1160-b', 'acct_1160B');
        $accounts->keep('digest-1160-a', 'acct_1160C');

        self::assertSame('acct_1160C', $accounts->known('digest-1160-a'), 'the newer answer');
        self::assertSame('acct_1160B', $accounts->known('digest-1160-b'));
        self::assertNull($accounts->known('DIGEST-1160-A'), 'a digest is its exact bytes');
    }

    public function testOnlyTheTwentyKeptLastAreRemembered(): void
    {
        $accounts = $this->accounts();
        for ($key = 1; $key <= 20; ++$key) {
            $accounts->keep("digest-1160-{$key}", "acct_{$key}");
        }
        $accounts->keep('digest-1160-1', 'acct_1'); // kept again: now the latest
        $accounts->keep('digest-1160-21', 'acct_21');

        self::assertSame('acct_1', $accounts->known('digest-1160-1'));
        self::assertNull($accounts->known('digest-1160-2'), 'the longest unkept is forgotten');
        self::assertSame('acct_3', $accounts->known('digest-1160-3'));
        self::assertSame('acct_21', $accounts->known('digest-1160-21'));
    }
}

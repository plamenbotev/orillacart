<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Http\Security\RateLimiter;
use PHPUnit\Framework\TestCase;

/**
 * What counts visitors' tries, the site's and the tests' alike (PLAN 1160): each guard and caller counted apart, a
 * caller's neighbours on one network counted as one, the shop's own guards held to the shop's limits whatever a
 * caller asks for, and a guard with no limit never refused. A fake that let more through would hide a form that
 * can be tried without end.
 */
abstract class RateLimiterContract extends TestCase
{
    abstract protected function limiter(): RateLimiter;

    /** A guard the shop does not know, of this test's own. */
    protected function guard(): string
    {
        return 'contract_' . bin2hex(random_bytes(4));
    }

    /** A caller of this test's own, on an IPv6 network of its own. */
    protected function caller(int $host = 1): string
    {
        return \sprintf('ip:2001:db8:%x:%x::%x', random_int(1, 0xFFFF), random_int(1, 0xFFFF), $host);
    }

    public function testACallerIsRefusedPastTheLimitForTheRestOfItsWindow(): void
    {
        $limiter = $this->limiter();
        $guard = $this->guard();
        $caller = $this->caller();

        for ($try = 1; $try <= 3; ++$try) {
            self::assertNull($limiter->hit($guard, $caller, [3, 600]), "try {$try}");
        }
        $wait = $limiter->hit($guard, $caller, [3, 600]);

        self::assertIsInt($wait, 'the fourth');
        self::assertGreaterThanOrEqual(1, $wait);
        self::assertLessThanOrEqual(600, $wait, 'at most the window');
    }

    public function testEachGuardAndCallerIsCountedApart(): void
    {
        $limiter = $this->limiter();
        $guard = $this->guard();
        $caller = $this->caller();
        self::assertNull($limiter->hit($guard, $caller, [1, 600]));

        self::assertNotNull($limiter->hit($guard, $caller, [1, 600]));
        self::assertNull($limiter->hit($guard, $this->caller(), [1, 600]), 'another caller');
        self::assertNull($limiter->hit($this->guard(), $caller, [1, 600]), 'another guard');
    }

    public function testCallersOfOneNetworkAreCountedAsOne(): void
    {
        $limiter = $this->limiter();
        $guard = $this->guard();
        $caller = $this->caller(1);
        self::assertNull($limiter->hit($guard, $caller, [1, 600]));

        self::assertNotNull($limiter->hit($guard, substr($caller, 0, -1) . '2', [1, 600]), 'another address of the same /64');
    }

    public function testTheShopsOwnGuardKeepsItsLimitWhateverTheCallerAsksFor(): void
    {
        $limiter = $this->limiter();
        $caller = $this->caller();
        // Five lookups of an order by its number and email an hour.
        for ($try = 1; $try <= 5; ++$try) {
            self::assertNull($limiter->hit('order_lookup', $caller, [1000, 600]), "try {$try}");
        }

        self::assertNotNull($limiter->hit('order_lookup', $caller, [1000, 600]));
    }

    public function testAGuardWithNoLimitIsNeverRefused(): void
    {
        $limiter = $this->limiter();
        $guard = $this->guard();
        $caller = $this->caller();

        for ($try = 1; $try <= 50; ++$try) {
            self::assertNull($limiter->hit($guard, $caller));
        }
    }

    public function testALimitOfNoneRefusesTheFirst(): void
    {
        self::assertNotNull($this->limiter()->hit($this->guard(), $this->caller(), [0, 600]));
    }
}

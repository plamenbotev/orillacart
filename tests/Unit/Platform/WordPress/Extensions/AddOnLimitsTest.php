<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use OrillaCart\Extension\Limit\RateLimit;
use OrillaCart\Extension\Registry;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use PHPUnit\Framework\TestCase;

/** An add-on's own limits, counted apart from the shop's (design 84, PLAN 1310). */
final class AddOnLimitsTest extends TestCase
{
    /** @var array<mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    public function testEachIsCountedByItselfUpToItsNumber(): void
    {
        $limits = LimitsInMemory::with(static fn(Registry $registry) => $registry->rateLimit(new RateLimit('acme_code', 2, 600)));

        self::assertSame([null, null], [$limits->hit('acme_code', 'booking:7'), $limits->hit('acme_code', 'booking:7')]);
        self::assertNotNull($limits->hit('acme_code', 'booking:7'));
        self::assertNull($limits->hit('acme_code', 'booking:8'));
        self::assertNull($limits->hit('acme_code', 'booking:7', 5), 'this one may more');
    }

    public function testALimitWithTheNameOfOneOfTheShopsIsAnother(): void
    {
        $counted = new CountingRateLimiter();
        LimitsInMemory::with(static fn(Registry $registry) => $registry->rateLimit(new RateLimit('coupons', 1, 1)), $counted)->hit('coupons', 'x');

        self::assertSame(['addon:coupons|x' => 1], $counted->hits);
    }

    public function testALimitNobodyRegisteredIsAMistake(): void
    {
        $this->expectException(\LogicException::class);
        LimitsInMemory::with(static function (): void {})->hit('acme_code', 'x');
    }

    public function testAVisitorIsAKeyOfTheirOwnAndNotTheirAddress(): void
    {
        $who = new FakeAuthorization();
        $limits = LimitsInMemory::with(static function (): void {}, who: $who);
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::5';
        $first = $limits->visitor();
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::99';
        self::assertSame($first, $limits->visitor(), 'one connection has them all');
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $second = $limits->visitor();
        $who->loggedIn = true;

        self::assertCount(3, array_unique([$first, $second, $limits->visitor()]));
        self::assertStringNotContainsString('203.0.113.7', $second);
    }
}

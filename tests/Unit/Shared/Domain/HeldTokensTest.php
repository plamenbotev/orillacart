<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Domain;

use OrillaCart\Shared\Domain\HeldTokens;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Shared\Domain\LastUse;
use PHPUnit\Framework\TestCase;

/** The one owner of a token pair's rotation, for an agent platform's link and an API key's grant alike (PLAN 1206). */
final class HeldTokensTest extends TestCase
{
    public function testARotationKeepsTheReplacedRefreshTokenForAFewSecondsOnly(): void
    {
        $now = new \DateTimeImmutable('2026-12-20 10:00:00 UTC');
        $first = HeldTokens::of(IssuedTokens::issued('access-1', 'refresh-1', $now, 3600, 86400));
        $old = IssuedTokens::digest('refresh-1');
        self::assertTrue($first->refreshes($old));
        self::assertFalse($first->replacedJustNow($old, $now, 60), 'nothing was replaced yet');

        $second = $first->rotated(IssuedTokens::issued('access-2', 'refresh-2', $now, 3600, 86400), $now);
        self::assertFalse($second->refreshes($old));
        self::assertTrue($second->refreshes(IssuedTokens::digest('refresh-2')));
        self::assertTrue($second->replacedJustNow($old, $now->modify('+59 seconds'), 60), 'two refreshes sent at once');
        self::assertFalse($second->replacedJustNow($old, $now->modify('+60 seconds'), 60), 'later, it was taken: the grant ends');
        self::assertFalse($second->replacedJustNow(IssuedTokens::digest('unknown'), $now, 60));
        self::assertTrue($first->refreshes($old), 'the pair before stays as it was');
        $access = IssuedTokens::digest('access-2');
        self::assertTrue($second->grants($access));
        self::assertFalse($second->grants(strtoupper($access)), 'the table compares without letter case; the token does not');
        self::assertFalse($second->grants(IssuedTokens::digest('access-1')));
        self::assertEquals($now->modify('+3600 seconds'), $second->accessExpiresAt());
        self::assertEquals($now->modify('+86400 seconds'), $second->refreshExpiresAt());
    }

    public function testAUseIsWrittenOnceInSoManySeconds(): void
    {
        $now = new \DateTimeImmutable('2026-12-20 10:00:00 UTC');
        self::assertTrue(LastUse::worthWriting(null, $now, 60));
        self::assertFalse(LastUse::worthWriting($now, $now->modify('+59 seconds'), 60));
        self::assertTrue(LastUse::worthWriting($now, $now->modify('+60 seconds'), 60));
    }
}

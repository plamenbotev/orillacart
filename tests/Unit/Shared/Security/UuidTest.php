<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Security;

use OrillaCart\Shared\Security\Uuid;
use PHPUnit\Framework\TestCase;

/** The one maker of random UUIDs (PLAN 1210): version 4, RFC 9562's variant, a new one each time. */
final class UuidTest extends TestCase
{
    public function testAUuidIsRandomOfVersionFour(): void
    {
        $made = array_map(static fn(): string => Uuid::random(), range(1, 50));
        foreach ($made as $uuid) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $uuid);
        }
        self::assertCount(50, array_unique($made));
    }
}

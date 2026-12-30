<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Extension\Rest\Access;
use OrillaCart\Shared\Security\Capability;
use PHPUnit\Framework\TestCase;

/** Whom a plugin lets in is one of the shop's own rights, by the name WordPress checks. */
final class AccessTest extends TestCase
{
    public function testEveryRightOfTheStaffIsOneOfTheShopsAndTheShopHasNoOther(): void
    {
        $named = [];
        foreach (Access::cases() as $access) {
            if (!\in_array($access, [Access::Anyone, Access::Server, Access::Customer, Access::FullManager], true)) {
                $named[] = $access->capability();
            }
        }

        self::assertEqualsCanonicalizing(array_values(Capability::rights()), $named);
        self::assertSame(Capability::MANAGE_SHOP, Access::FullManager->capability());
        self::assertNull(Access::Anyone->capability());
        self::assertNull(Access::Server->capability());
    }
}

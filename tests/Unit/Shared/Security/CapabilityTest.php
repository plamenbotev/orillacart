<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Security;

use OrillaCart\Shared\Security\Capability;
use PHPUnit\Framework\TestCase;

final class CapabilityTest extends TestCase
{
    public function testAFullManagerHoldsEveryRight(): void
    {
        self::assertEqualsCanonicalizing(Capability::all(), Capability::held([Capability::MANAGE_SHOP, 'edit_posts']));
    }

    public function testChangingIncludesLookingAndNothingElse(): void
    {
        self::assertEqualsCanonicalizing(
            [Capability::ORDERS, Capability::VIEW_ORDERS, Capability::STAFF],
            Capability::held([Capability::ORDERS]),
        );
        self::assertEqualsCanonicalizing(
            [Capability::REFUNDS, Capability::VIEW_ORDERS, Capability::STAFF],
            Capability::held([Capability::REFUNDS]),
        );
    }

    public function testLookingDoesNotGiveChanging(): void
    {
        self::assertEqualsCanonicalizing([Capability::VIEW_CATALOG, Capability::STAFF], Capability::held([Capability::VIEW_CATALOG]));
    }

    public function testTheRightToRunCodeIsNotQuietlyEveryRight(): void
    {
        // It amounts to all, and the screens say so; the checks still ask for each right by name.
        self::assertNotContains(Capability::REFUNDS, Capability::held([Capability::EXTENSIONS]));
        self::assertNotContains(Capability::MANAGE_SHOP, Capability::held([Capability::EXTENSIONS]));
    }

    public function testEachWayOfLookingKnowsItsWayOfChanging(): void
    {
        self::assertSame(Capability::ORDERS, Capability::changing(Capability::VIEW_ORDERS));
        self::assertSame(Capability::SETTINGS, Capability::changing(Capability::VIEW_SETTINGS));
        self::assertNull(Capability::changing(Capability::VIEW_REPORTS), 'the reports have nothing to change');
        self::assertNull(Capability::changing(Capability::STAFF));
        self::assertNull(Capability::changing('edit_posts'));
    }

    public function testARightHasAWordAddOnsNameItBy(): void
    {
        self::assertSame(Capability::ORDERS, Capability::named('orders'));
        self::assertSame(Capability::VIEW_REPORTS, Capability::named('view_reports'));
        self::assertSame('orders', Capability::word(Capability::ORDERS));
        self::assertCount(\count(Capability::rights()), Capability::words());
        // An allow-list: neither everything, nor being staff, nor anything of WordPress has a word.
        foreach (['manage_orillacart', 'staff', 'manage_options', 'read', '', 'Orders', 'orillacart_orders'] as $word) {
            self::assertNull(Capability::named($word), $word);
        }
    }

    public function testWordPressCapabilitiesGiveNothingOfTheShop(): void
    {
        self::assertSame([], Capability::held(['manage_options', 'edit_posts', 'read']));
        self::assertFalse(Capability::isStaff(Capability::ACCOUNT));
        self::assertTrue(Capability::isStaff(Capability::VIEW_REPORTS));
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Security;

use OrillaCart\Extension\Rest\Access;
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

    public function testAnAddOnsRightIsKnownByItsShapeAndIsNoneOfTheShops(): void
    {
        $right = Capability::added('bookings_manage');

        self::assertTrue(Capability::isStaff($right));
        foreach (['orillacart_addon_', 'orillacart_addon_Up', "orillacart_addon_a\n", 'orillacart_addon_' . str_repeat('a', 41), 'addon_a', 'manage_options'] as $none) {
            self::assertFalse(Capability::isAdded($none), $none);
        }
        self::assertSame([$right, Capability::STAFF], Capability::held([$right, 'edit_posts']));
        self::assertSame([$right, Capability::ORDERS], Capability::given([$right, Capability::MANAGE_SHOP, Capability::STAFF, 'manage_options', Capability::ORDERS]));
        self::assertTrue(Capability::covers([Capability::MANAGE_SHOP], $right), 'a full manager holds it though no list of theirs says so');
        self::assertFalse(Capability::covers([Capability::MANAGE_SHOP], 'manage_options'));
        self::assertFalse(Capability::covers([Capability::ORDERS], $right));
    }

    public function testTheExtensionApiHasAWordForEachRight(): void
    {
        $words = array_map(static fn(Access $access): string => $access->value, Access::cases());

        self::assertEqualsCanonicalizing(['anyone', 'server', 'customer', 'full_manager', ...Capability::words()], $words);
    }
}

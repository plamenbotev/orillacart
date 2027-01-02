<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Platform\WordPress\Extensions;

use OrillaCartExtensions\Platform\WordPress\Extensions\ShopMenuScreens;
use PHPUnit\Framework\TestCase;

/** A frame opens the screens of the shop's menus, and no other page of the admin. */
final class ShopMenuScreensTest extends TestCase
{
    public function testOnlyThePagesOfTheShopsMenusAreScreens(): void
    {
        $screens = ShopMenuScreens::of([
            // As WordPress keeps them: a menu is false, a page names its menu.
            'orillacart' => 'orillacart',
            'orillacart-orders' => 'orillacart',
            'orillacart-x-gifts-list' => 'orillacart',
            'orillacart-addon-rates' => 'orillacart',
            'orillacart-stock' => 'edit.php?post_type=orillacart_product',
            // The menu's link to a page, not a page.
            'admin.php?page=orillacart-stock' => 'edit.php?post_type=orillacart_product',
            // Pages of no menu: they ask whoever opens them for a yes.
            'orillacart-connect' => '',
            'orillacart-approve' => '',
            'orillacart-null' => null,
            'orillacart-top' => false,
            // Another plugin's, in its own menu and in the shop's.
            'orillacart-lookalike' => 'options-general.php',
            'other-plugin' => 'orillacart',
            'Orillacart-Orders' => 'orillacart',
            "orillacart-x\n" => 'orillacart',
            7 => 'orillacart',
        ]);

        self::assertSame(['orillacart', 'orillacart-addon-rates', 'orillacart-orders', 'orillacart-stock', 'orillacart-x-gifts-list'], $screens);
        self::assertSame([], ShopMenuScreens::of([]));
    }
}

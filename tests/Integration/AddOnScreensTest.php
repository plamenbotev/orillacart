<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Admin\AdminPageRegistrar;
use OrillaCart\Platform\WordPress\Extensions\AddedScreen;
use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Shared\Security\Capability;

/**
 * The admin screen of an add-on (design 84, PLAN 1301) in WordPress's own menu: the test site's add-on registers it,
 * with a staff right of its own.
 */
final class AddOnScreensTest extends RestTestCase
{
    private const string SLUG = 'orillacart-addon-test_bookings';
    private const string HOOK = 'shop_page_' . self::SLUG;
    private const string ROLE = 'orillacart_test_front_desk';

    /** @var array<string, mixed> what WordPress keeps of the menu */
    private array $menus = [];

    protected function setUp(): void
    {
        parent::setUp();
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        // Another test may have built the menu, and with it the screen, in this process already.
        remove_all_actions(self::HOOK);
        foreach (['menu', 'submenu', '_wp_submenu_nopriv', '_wp_real_parent_file'] as $name) {
            $this->menus[$name] = $GLOBALS[$name] ?? [];
            $GLOBALS[$name] = [];
        }
    }

    protected function tearDown(): void
    {
        remove_all_actions(self::HOOK);
        wp_dequeue_script(self::SLUG);
        wp_deregister_script(self::SLUG);
        wp_dequeue_style(self::SLUG);
        wp_deregister_style(self::SLUG);
        foreach ($this->menus as $name => $kept) {
            $GLOBALS[$name] = $kept;
        }
        $user = get_user_by('login', 'orillacart_' . self::ROLE);
        if ($user instanceof \WP_User) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($user->ID);
        }
        remove_role(self::ROLE);
        parent::tearDown();
    }

    public function testItIsBeforeSystemForAFullManagerWithItsTitleAsText(): void
    {
        $this->actAs('administrator');
        $entries = $this->entries();

        $slugs = array_column($entries, 2);
        $at = array_search(self::SLUG, $slugs, true);
        self::assertIsInt($at);
        self::assertLessThan(array_search('orillacart-status', $slugs, true), $at);
        self::assertSame('Tables &lt;3', $entries[$at][0]);
        self::assertSame(Capability::added('test_bookings'), $entries[$at][1]);
        self::assertSame('orillacart', $slugs[0], 'Shop still opens Home');
    }

    public function testStaffWithoutTheRightDoNotSeeIt(): void
    {
        $this->actAs(ShopCapabilities::ORDER_DESK);

        self::assertNotContains(self::SLUG, array_column($this->entries(), 2));
        set_current_screen('dashboard');
        do_action('admin_enqueue_scripts', self::HOOK);
        self::assertFalse(wp_script_is(self::SLUG));
    }

    public function testStaffWithOnlyItsRightSeeTheShopMenuAndLandOnIt(): void
    {
        global $menu;
        add_role(self::ROLE, 'Front desk', ['read' => true, Capability::added('test_bookings') => true]);
        $this->actAs(self::ROLE);

        // WordPress opens the first of a menu's entries when the menu is clicked.
        self::assertSame([self::SLUG], array_column($this->entries(), 2));
        self::assertIsArray($menu);
        $shop = array_find($menu, static fn(mixed $entry): bool => \is_array($entry) && ($entry[2] ?? null) === AdminPageRegistrar::MENU_SLUG);
        self::assertIsArray($shop);
        self::assertIsString($shop[1]);
        self::assertTrue(current_user_can($shop[1]));
    }

    public function testStaffWhoMayNotOpenHomeLandOnTheirOwnFirstScreen(): void
    {
        add_role(self::ROLE, 'Front desk', ['read' => true, Capability::VIEW_CUSTOMERS => true, Capability::added('test_bookings') => true]);
        $this->actAs(self::ROLE);

        self::assertSame(['orillacart-customers', self::SLUG], array_column($this->entries(), 2));
    }

    public function testItShowsItsHeadingAndAnEmptyElementAndLoadsItsFilesThere(): void
    {
        $this->actAs('administrator');
        $this->entries();
        set_current_screen(self::HOOK);

        do_action('admin_enqueue_scripts', 'shop_page_orillacart-orders');
        self::assertFalse(wp_script_is(self::SLUG), 'on its own screen only');
        do_action('admin_enqueue_scripts', self::HOOK);
        ob_start();
        do_action(self::HOOK);
        $page = (string) ob_get_clean();

        self::assertSame('<div class="wrap"><h1>Bookings &amp; &lt;b&gt;tables&lt;/b&gt;</h1><div id="' . self::SLUG . '"></div></div>', $page);
        self::assertTrue(wp_script_is(self::SLUG));
        self::assertTrue(wp_style_is(self::SLUG));
        self::assertTrue(wp_style_is('wp-components'));
        $script = wp_scripts()->registered[self::SLUG];
        self::assertSame(plugins_url('test-shop/bookings.js'), $script->src);
        self::assertSame(['wp-element', 'wp-api-fetch'], $script->deps);
        self::assertSame('1.2', $script->ver);
    }

    public function testOneThatIsSettingsIsATabOfTheShopsSettingsAndNoEntryOfItsOwn(): void
    {
        $this->actAs('administrator');
        $entries = $this->entries();
        $slug = AddedScreen::SHOP . 'addon-test_rates';
        $own = array_find($entries, static fn(array $entry): bool => $entry[2] === $slug);
        self::assertNotNull($own);
        self::assertSame(AdminPageRegistrar::HIDDEN_CLASS, $own[4] ?? null, 'reached by the tabs');

        $hook = 'shop_page_' . $slug;
        set_current_screen($hook);
        try {
            do_action('admin_enqueue_scripts', $hook);
            ob_start();
            do_action($hook);
            $page = (string) ob_get_clean();
            self::assertStringContainsString('<div id="orillacart-admin-settings-nav"></div><div><h1>', $page, 'the settings\' list beside it');
            self::assertTrue(wp_script_is('orillacart-settings-nav'));
            self::assertStringContainsString('<div id="' . $slug . '"></div>', $page);
            $told = wp_scripts()->get_data($slug, 'before');
            self::assertIsArray($told);
            self::assertStringContainsString('"page":"addon\u002dtest_rates"', implode("\n", array_filter($told, \is_string(...))));
        } finally {
            remove_all_actions($hook);
            wp_dequeue_script($slug);
            wp_deregister_script($slug);
            wp_dequeue_script('orillacart-settings-nav');
            wp_deregister_script('orillacart-settings-nav');
        }
    }

    /** @return list<array<mixed>> the entries of the Shop menu, as this user has them */
    private function entries(): array
    {
        global $submenu;
        do_action('admin_menu');
        self::assertIsArray($submenu);
        $entries = $submenu[AdminPageRegistrar::MENU_SLUG] ?? [];
        self::assertIsArray($entries);

        return array_values(array_filter($entries, \is_array(...)));
    }
}

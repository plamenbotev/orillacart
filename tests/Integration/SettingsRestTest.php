<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Admin\AdminPageRegistrar;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Shared\Http\Routing\RouteCollection;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\ShopMenu;

/**
 * The settings routes through the real WordPress REST server: registration, permission callback,
 * HTTP kernel, middleware, serializer and option storage.
 */
final class SettingsRestTest extends RestTestCase
{
    private const string ROUTE = '/settings';
    private const array VALID = ['currency' => 'USD', 'fewer_decimals' => 0, 'weight_unit' => 'lb', 'dimension_unit' => 'in', 'shop_country' => 'US', 'shop_state' => 'NY'];
    /** What the shop has without saying otherwise, besides the fields above. */
    private const array UNSAID = ['shop_postcode' => null, 'currency_sign' => '', 'currency_position' => 'after_space', 'catalog_only' => false, 'hide_prices' => false, 'sell_to' => [], 'show_lowest_price' => false];

    /** @var list<array<array-key, mixed>> arguments of each orillacart_settings_changed action */
    private array $announced = [];

    private \Closure $listener;

    protected function setUp(): void
    {
        parent::setUp();
        delete_option(OptionSettingsRepository::OPTION);
        $this->listener = function (mixed ...$arguments): void {
            $this->announced[] = $arguments;
        };
        add_action('orillacart_settings_changed', $this->listener, 10, 2);
    }

    protected function tearDown(): void
    {
        remove_action('orillacart_settings_changed', $this->listener, 10);
        delete_option(OptionSettingsRepository::OPTION);
        parent::tearDown();
    }

    public function testAdministratorsHoldTheShopCapability(): void
    {
        $administrator = get_role('administrator');
        self::assertNotNull($administrator);
        self::assertTrue($administrator->has_cap(Capability::MANAGE_SHOP));
    }

    public function testWordPressItselfRefusesVisitorsBeforeThePluginRuns(): void
    {
        $endpoints = rest_get_server()->get_routes(RouteCollection::REST_NAMESPACE)[self::NAMESPACE . self::ROUTE] ?? null;
        self::assertIsArray($endpoints);
        self::assertNotEmpty($endpoints);

        foreach ($endpoints as $endpoint) {
            self::assertIsArray($endpoint);
            self::assertIsCallable($endpoint['permission_callback'] ?? null);
            $result = ($endpoint['permission_callback'])(new \WP_REST_Request('GET', self::NAMESPACE . self::ROUTE));
            self::assertInstanceOf(\WP_Error::class, $result);
            self::assertSame(['status' => 401], $result->get_error_data());
        }
    }

    public function testVisitorsGet401(): void
    {
        $response = $this->request('GET', self::ROUTE);

        self::assertSame(401, $response->get_status());
        self::assertSame('orillacart_unauthorized', $this->data($response)['code']);
    }

    public function testUsersWithoutTheCapabilityGet403(): void
    {
        $this->actAs('editor');

        self::assertSame(403, $this->request('GET', self::ROUTE)->get_status());
        self::assertSame(403, $this->request('PUT', self::ROUTE, self::VALID, nonce: true)->get_status());
        self::assertFalse(get_option(OptionSettingsRepository::OPTION));
    }

    public function testAdministratorsReadTheDefaults(): void
    {
        $this->actAs('administrator');

        $response = $this->request('GET', self::ROUTE);

        self::assertSame(200, $response->get_status());
        self::assertSame(
            array_replace(['currency' => 'EUR', 'price_decimals' => 2, 'weight_unit' => 'kg', 'dimension_unit' => 'cm', 'shop_country' => null, 'shop_state' => null, 'weight_units' => ['kg', 'g', 'lb', 'oz'], 'dimension_units' => ['cm', 'm', 'mm', 'in']]
                + array_diff_key(self::UNSAID, ['show_lowest_price' => true]) + ['currency_positions' => ['before', 'before_space', 'after', 'after_space'], 'show_lowest_price' => false, 'fewer_decimals' => null, 'currency_decimals' => 2, 'remove_data_on_uninstall' => false, 'low_stock_threshold' => 2, 'unpaid_hold_days' => 7, 'return_days' => null, 'minimum_order' => null, 'report_day' => 'paid', 'free_items_on_return' => 'spread', 'history_days' => 365, 'unpaid_orders_each' => 3, 'guests_at_unpaid_limit' => 'confirm_email', 'refuse_without_maker' => false, 'goods_from' => null], ['sell_to' => null]), // everywhere, as an update says it
            $this->data($response),
        );
    }

    /** PLAN 1141: "everywhere" reads back as an update says it (left out, null), so settings read are saved back as they are. */
    public function testSettingsReadAreSavedBackUnchanged(): void
    {
        $this->actAs('administrator');
        $read = $this->data($this->request('GET', self::ROUTE));
        self::assertIsArray($read);
        /** @var array<string, mixed> $read */
        self::assertArrayHasKey('sell_to', $read);
        self::assertNull($read['sell_to'], 'everywhere');

        $saved = $this->request('PUT', self::ROUTE, array_diff_key($read, array_flip(['weight_units', 'dimension_units', 'currency_positions', 'price_decimals', 'currency_decimals'])), nonce: true);

        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
    }

    public function testSavingNeedsAValidNonce(): void
    {
        $this->actAs('administrator');

        $missing = $this->request('PUT', self::ROUTE, self::VALID);
        self::assertSame(403, $missing->get_status());
        self::assertSame('orillacart_invalid_nonce', $this->data($missing)['code']);

        self::assertSame(403, $this->request('PUT', self::ROUTE, self::VALID, nonce: 'forged')->get_status());
        self::assertFalse(get_option(OptionSettingsRepository::OPTION));
    }

    public function testAdministratorsSaveAndWordPressHearsAboutIt(): void
    {
        $this->actAs('administrator');

        $response = $this->request('PUT', self::ROUTE, self::VALID, nonce: true);

        self::assertSame(200, $response->get_status());
        self::assertSame('USD', $this->data($response)['currency']);
        $rest = ['remove_data_on_uninstall' => false, 'low_stock_threshold' => 2, 'unpaid_hold_days' => 7, 'return_days' => null, 'minimum_order' => null, 'report_day' => 'paid', 'free_items_on_return' => 'spread', 'history_days' => 365, 'unpaid_orders_each' => 3, 'guests_at_unpaid_limit' => 'confirm_email', 'refuse_without_maker' => false, 'goods_from' => null];
        self::assertSame(self::VALID + self::UNSAID + $rest, get_option(OptionSettingsRepository::OPTION));
        $before = ['currency' => 'EUR', 'fewer_decimals' => null, 'weight_unit' => 'kg', 'dimension_unit' => 'cm', 'shop_country' => null, 'shop_state' => null];
        self::assertSame([[self::VALID + self::UNSAID + $rest + ['price_decimals' => 0], $before + self::UNSAID + $rest + ['price_decimals' => 2]]], $this->announced, 'add-ons hear every setting');
        self::assertSame('USD', $this->data($this->request('GET', self::ROUTE))['currency']);
    }

    /** Whoever holds the settings right saves the settings, all but what deleting the plugin removes: that is a full manager's. */
    public function testOnlyAFullManagerChangesWhatDeletingThePluginRemoves(): void
    {
        add_role('orillacart_test_settings_keeper', 'Settings keeper', ['read' => true, Capability::SETTINGS => true, Capability::VIEW_SETTINGS => true]);
        try {
            $this->actAs('orillacart_test_settings_keeper');

            $refused = $this->request('PUT', self::ROUTE, self::VALID + ['remove_data_on_uninstall' => true], nonce: true);
            self::assertSame([422, 'orillacart_full_manager_only'], [$refused->get_status(), $this->data($refused)['code']]);
            self::assertFalse(get_option(OptionSettingsRepository::OPTION), 'nothing of the request is saved');

            foreach ([[], ['remove_data_on_uninstall' => false]] as $asIs) {
                $saved = $this->request('PUT', self::ROUTE, self::VALID + $asIs, nonce: true);
                self::assertSame([200, 'USD', false], [$saved->get_status(), $this->data($saved)['currency'], $this->data($saved)['remove_data_on_uninstall']]);
            }

            $this->actAs('administrator');
            self::assertTrue($this->data($this->request('PUT', self::ROUTE, self::VALID + ['remove_data_on_uninstall' => true], nonce: true))['remove_data_on_uninstall']);

            $this->actAs('orillacart_test_settings_keeper');
            $kept = $this->request('PUT', self::ROUTE, ['currency' => 'EUR'] + self::VALID, nonce: true);
            self::assertSame([200, 'EUR', true], [$kept->get_status(), $this->data($kept)['currency'], $this->data($kept)['remove_data_on_uninstall']], 'left out, it stays as the manager set it');
            self::assertSame(422, $this->request('PUT', self::ROUTE, self::VALID + ['remove_data_on_uninstall' => false], nonce: true)->get_status());
            $stored = get_option(OptionSettingsRepository::OPTION);
            self::assertIsArray($stored);
            self::assertSame(['EUR', true], [$stored['currency'], $stored['remove_data_on_uninstall']]);
        } finally {
            $user = get_user_by('login', 'orillacart_orillacart_test_settings_keeper');
            if ($user instanceof \WP_User) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user->ID);
            }
            remove_role('orillacart_test_settings_keeper');
        }
    }

    public function testInvalidValuesAreRefusedPerField(): void
    {
        $this->actAs('administrator');

        $response = $this->request('PUT', self::ROUTE, ['currency' => 'dollars', 'fewer_decimals' => -1, 'weight_unit' => 'stone', 'dimension_unit' => 'in'], nonce: true);

        self::assertSame(422, $response->get_status());
        self::assertSame(['currency', 'fewer_decimals', 'weight_unit'], array_column($this->violations($response), 'field'));
        self::assertFalse(get_option(OptionSettingsRepository::OPTION));
    }

    public function testTheShopAddressMustExist(): void
    {
        $this->actAs('administrator');

        $response = $this->request('PUT', self::ROUTE, ['shop_state' => 'ON'] + self::VALID, nonce: true);

        self::assertSame(422, $response->get_status());
        self::assertSame('orillacart_unknown_state', $this->data($response)['code']);
        self::assertFalse(get_option(OptionSettingsRepository::OPTION));
    }

    public function testUnexpectedFieldsAreRefused(): void
    {
        $this->actAs('administrator');

        $response = $this->request('PUT', self::ROUTE, self::VALID + ['is_admin' => true], nonce: true);

        self::assertSame(422, $response->get_status());
        self::assertSame([['field' => 'is_admin', 'message' => 'This field is not expected.']], $this->violations($response));
        self::assertFalse(get_option(OptionSettingsRepository::OPTION));
    }

    public function testTheShopMenuShowsTheSettingsScreen(): void
    {
        global $submenu;
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $this->actAs('administrator');
        // Another test may have built the menu in this process already: this one starts from none.
        $GLOBALS['menu'] = [];
        $GLOBALS['submenu'] = [];

        do_action('admin_menu');

        self::assertIsArray($submenu);
        $items = $submenu[AdminPageRegistrar::MENU_SLUG] ?? [];
        self::assertIsArray($items);
        // Design 52: one entry per group; the group's other pages are in the submenu but hidden, reached as tabs.
        $isHidden = static fn(mixed $item): bool => \is_array($item) && ($item[4] ?? '') === AdminPageRegistrar::HIDDEN_CLASS;
        // An extension's own screens (design 60) sit before System; a test extension left by another test is not this test's business.
        $shown = array_values(array_filter($items, static fn(mixed $item): bool => !$isHidden($item) && !(\is_array($item) && \is_string($item[2] ?? null) && preg_match('/^orillacart-(x|addon)-/', $item[2]) === 1)));
        self::assertSame(['Home', 'Orders', 'Customers', 'Marketing', 'Reports', 'Settings', 'System'], array_column($shown, 0));
        $hidden = array_column(array_filter($items, $isHidden), 2);
        self::assertContains('orillacart-tax', $hidden, 'Tax is a tab of Settings');
        self::assertContains('orillacart-setup', $hidden, 'the setup is reached by its links');
        // Design 88: what is about products is in the Products menu, by the address every screen of the shop has.
        $products = $submenu[ShopMenu::PRODUCTS] ?? [];
        self::assertIsArray($products);
        self::assertSame([
            'Stock' => 'admin.php?page=orillacart-stock',
            'Price rules' => 'admin.php?page=orillacart-price-rules',
            'Makers' => 'admin.php?page=orillacart-makers',
            'Attributes and filters' => 'admin.php?page=orillacart-attribute-sets',
            'Import and export' => 'admin.php?page=orillacart-exchange',
        ], array_column(array_filter($products, static fn(mixed $item): bool => !$isHidden($item)), 2, 0));
        self::assertNotContains('orillacart-stock', array_column($items, 2));
    }

    public function testWhoLooksAfterTheProductsAloneFindsThemUnderProductsAndHasNoShopMenu(): void
    {
        global $submenu, $menu;
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $this->actAs('subscriber');
        $user = wp_get_current_user();
        $user->add_cap(Capability::STAFF);
        $user->add_cap(Capability::VIEW_CATALOG);
        $GLOBALS['menu'] = [];
        $GLOBALS['submenu'] = [];

        try {
            do_action('admin_menu');

            self::assertIsArray($menu);
            self::assertIsArray($submenu);
            self::assertNotContains(AdminPageRegistrar::MENU_SLUG, array_column($menu, 2));
            $products = $submenu[ShopMenu::PRODUCTS] ?? [];
            self::assertIsArray($products);
            self::assertContains('admin.php?page=orillacart-stock', array_column($products, 2));
        } finally {
            $user->remove_cap(Capability::STAFF);
            $user->remove_cap(Capability::VIEW_CATALOG);
        }
    }

    public function testASettingsTabKnowsItsGroupAndTheOtherTabs(): void
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        $this->actAs('administrator');
        do_action('admin_menu');

        // The screen's frame reads the group and tabs the registrar prints before the page's script.
        set_current_screen('shop_page_orillacart-tax');
        do_action('admin_enqueue_scripts', 'shop_page_orillacart-tax');
        $printed = wp_scripts()->get_data('orillacart-tax', 'before');
        self::assertIsArray($printed);
        $line = array_values(array_filter($printed, static fn(mixed $line): bool => \is_string($line) && str_starts_with($line, 'window.orillacartAdmin = ')))[0] ?? null;
        self::assertIsString($line);
        $navigation = json_decode(substr($line, \strlen('window.orillacartAdmin = '), -1), true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($navigation);
        self::assertSame('tax', $navigation['page']);
        self::assertSame('Settings', $navigation['group']);
        self::assertIsArray($navigation['tabs']);
        self::assertSame(['settings', 'pages', 'invoices', 'storefront', 'tax', 'shipping', 'payments', 'emails', 'forms', 'integrations', 'advanced', 'addon-extensions', 'addon-test_rates'], array_column($navigation['tabs'], 'id'));
        $first = $navigation['tabs'][0];
        self::assertIsArray($first);
        self::assertIsString($first['href']);
        self::assertStringEndsWith('admin.php?page=orillacart-settings', $first['href']);
    }
}

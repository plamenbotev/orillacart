<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Assistant\Application\AssistantTools;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Platform\WordPress\Admin\AdminPageRegistrar;
use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Platform\WordPress\Security\WordPressStaffRoles;
use OrillaCart\Shared\Security\Capability;

/**
 * The shop's staff roles in a real WordPress (design 78): each does its own work through the REST server and is
 * refused the rest, a full manager passes everything, and a customer nothing.
 */
final class StaffRightsTest extends RestTestCase
{
    /** One route of each right: looking and changing. An id that is nobody's, so a call let through finds nothing. */
    private const array ROUTES = [
        Capability::VIEW_ORDERS => ['GET', '/orders'],
        Capability::ORDERS => ['PUT', '/orders/999999/status'],
        Capability::REFUNDS => ['POST', '/orders/999999/refunds'],
        Capability::VIEW_CUSTOMERS => ['GET', '/customers'],
        Capability::CUSTOMERS => ['PUT', '/customers/999999/groups'],
        Capability::VIEW_CATALOG => ['GET', '/price-rules'],
        Capability::CATALOG => ['DELETE', '/price-rules/999999'],
        Capability::VIEW_MARKETING => ['GET', '/coupons'],
        Capability::MARKETING => ['DELETE', '/coupons/999999'],
        Capability::VIEW_REPORTS => ['GET', '/reports/sales'],
        Capability::VIEW_SETTINGS => ['GET', '/settings'],
        Capability::SETTINGS => ['DELETE', '/forms/999999'],
        Capability::VIEW_EXTENSIONS => ['GET', '/addons/extensions'],
        Capability::EXTENSIONS => ['DELETE', '/addons/extensions/no_such_extension'],
        Capability::MANAGE_SHOP => ['GET', '/change-log'],
    ];

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function roles(): iterable
    {
        yield 'a full manager' => [ShopCapabilities::SHOP_MANAGER, array_keys(self::ROUTES)];
        yield 'an administrator' => ['administrator', array_keys(self::ROUTES)];
        yield 'the order desk' => [ShopCapabilities::ORDER_DESK, [Capability::VIEW_ORDERS, Capability::ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG]];
        yield 'the order desk with refunds' => [ShopCapabilities::ORDER_DESK_REFUNDS, [Capability::VIEW_ORDERS, Capability::ORDERS, Capability::REFUNDS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG]];
        yield 'a catalog editor' => [ShopCapabilities::CATALOG_EDITOR, [Capability::VIEW_CATALOG, Capability::CATALOG]];
        yield 'a marketer' => [ShopCapabilities::MARKETER, [Capability::VIEW_MARKETING, Capability::MARKETING, Capability::VIEW_CATALOG, Capability::VIEW_REPORTS]];
        yield 'a bookkeeper' => [ShopCapabilities::BOOKKEEPER, [Capability::VIEW_REPORTS, Capability::VIEW_ORDERS]];
        yield 'a customer' => ['subscriber', []];
        yield 'an editor of the site' => ['editor', []];
    }

    /**
     * @param list<string> $may
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function testARoleDoesItsWorkAndIsRefusedTheRest(string $role, array $may): void
    {
        $this->actAs($role);

        foreach (self::ROUTES as $right => [$method, $route]) {
            $status = $this->request($method, $route, [], nonce: $method !== 'GET')->get_status();
            if (\in_array($right, $may, true)) {
                self::assertNotSame(403, $status, "{$method} {$route} is theirs ({$right})");
                self::assertNotSame(401, $status);
            } else {
                self::assertSame(403, $status, "{$method} {$route} needs {$right}");
            }
        }
        self::assertSame($may !== [], current_user_can(Capability::STAFF));
    }

    public function testLookingAtWhatARouteAlsoChangesAsksOnlyForLooking(): void
    {
        add_role('orillacart_test_onlooker', 'Onlooker', ['read' => true, Capability::VIEW_SETTINGS => true]);
        try {
            $this->actAs('orillacart_test_onlooker');

            self::assertSame(200, $this->request('GET', '/opening')->get_status());
            self::assertSame(403, $this->request('DELETE', '/opening', [], nonce: true)->get_status());
            self::assertSame(403, $this->request('PUT', '/opening', [], nonce: true)->get_status());
        } finally {
            $user = get_user_by('login', 'orillacart_orillacart_test_onlooker');
            if ($user instanceof \WP_User) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user->ID);
            }
            remove_role('orillacart_test_onlooker');
        }
    }

    /**
     * What an extension's runs touched (the shop's answers in its recordings, its run log, the records it keeps)
     * holds customers' and orders' data and what it was given: staff who may only look at extensions see their
     * list and their code, not that.
     */
    public function testLookingAtExtensionsShowsNotWhatTheirRunsTouched(): void
    {
        add_role('orillacart_test_extension_onlooker', 'Extension onlooker', ['read' => true, Capability::VIEW_EXTENSIONS => true]);
        try {
            $this->actAs('orillacart_test_extension_onlooker');

            self::assertSame(200, $this->request('GET', '/addons/extensions')->get_status());
            foreach (['/addons/extensions/no_such_extension/recordings', '/addons/extensions/no_such_extension/recordings/1', '/addons/extensions/no_such_extension/runs', '/addons/extensions/no_such_extension/data'] as $route) {
                self::assertSame(403, $this->request('GET', $route)->get_status(), $route);
            }
        } finally {
            $user = get_user_by('login', 'orillacart_orillacart_test_extension_onlooker');
            if ($user instanceof \WP_User) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user->ID);
            }
            remove_role('orillacart_test_extension_onlooker');
        }
    }

    public function testAnExtensionsFieldsAreChangedByWhoeverMayChangeTheRecord(): void
    {
        $this->actAs(ShopCapabilities::ORDER_DESK);

        self::assertNotSame(403, $this->request('PUT', '/orders/999999/extensions/loyalty', ['fields' => []], nonce: true)->get_status());
        self::assertSame(403, $this->request('PUT', '/products/999999/extensions/loyalty', ['fields' => []], nonce: true)->get_status(), 'the catalog is not the order desk\'s to change');
        self::assertSame(403, $this->request('PUT', '/customers/999999/extensions/loyalty', ['fields' => []], nonce: true)->get_status(), 'the order desk looks at customers, no more');
    }

    public function testAScreenIsToldWhenItsUserMayOnlyLook(): void
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';

        foreach ([[ShopCapabilities::BOOKKEEPER, true], [ShopCapabilities::ORDER_DESK, false]] as [$role, $onlyLooks]) {
            $this->actAs($role);
            do_action('admin_menu');
            set_current_screen('shop_page_orillacart-orders');
            wp_scripts()->add_data('orillacart-orders', 'before', []);
            do_action('admin_enqueue_scripts', 'shop_page_orillacart-orders');
            $printed = wp_scripts()->get_data('orillacart-orders', 'before');
            self::assertIsArray($printed);
            $line = array_values(array_filter($printed, static fn(mixed $line): bool => \is_string($line) && str_starts_with($line, 'window.orillacartAdmin = ')))[0] ?? null;
            self::assertIsString($line, $role);
            $navigation = json_decode(substr($line, \strlen('window.orillacartAdmin = '), -1), true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($navigation);

            self::assertSame($onlyLooks, $navigation['read_only'], $role);
            self::assertIsArray($navigation['rights']);
            self::assertContains(Capability::VIEW_ORDERS, $navigation['rights']);
            self::assertNotContains(Capability::SETTINGS, $navigation['rights']);
        }
    }

    public function testAFullManagerMakesARoleOfTheirOwnAndAKeyCanBeHeldToIt(): void
    {
        $this->actAs(ShopCapabilities::ORDER_DESK);
        self::assertSame(403, $this->request('GET', '/staff-roles')->get_status(), 'who may do what is a full manager\'s to say');
        $this->actAs('administrator');
        self::assertSame('orillacart_unknown_right', $this->data($this->request('POST', '/staff-roles', ['name' => 'Too much', 'rights' => ['manage_options']], nonce: true))['code']);

        $made = $this->data($this->request('POST', '/staff-roles', ['name' => 'Returns clerk', 'rights' => [Capability::VIEW_ORDERS, Capability::REFUNDS]], nonce: true));
        self::assertIsArray($made['roles']);
        $clerk = array_values(array_filter($made['roles'], static fn(mixed $role): bool => \is_array($role) && $role['name'] === 'Returns clerk'))[0] ?? null;
        self::assertIsArray($clerk);
        $slug = $clerk['slug'];
        self::assertIsString($slug);
        try {
            self::assertSame([Capability::VIEW_ORDERS, Capability::REFUNDS], $clerk['rights']);
            self::assertNotContains(ShopCapabilities::SHOP_MANAGER, array_column($made['roles'], 'slug'), 'Shop manager is everything, always');
            $role = get_role($slug);
            self::assertInstanceOf(\WP_Role::class, $role);
            self::assertSame(['read', Capability::VIEW_ORDERS, Capability::REFUNDS, Capability::STAFF], array_keys(array_filter($role->capabilities)), 'of WordPress, only reading');

            // The role does its work through the routes, and can be a key's.
            $this->actAs($slug);
            self::assertSame(200, $this->request('GET', '/orders')->get_status());
            self::assertSame(403, $this->request('PUT', '/orders/999999/status', [], nonce: true)->get_status());
            self::assertNotSame(403, $this->request('POST', '/orders/999999/refunds', [], nonce: true)->get_status());
            $this->actAs('administrator');
            $roles = $this->data($this->request('GET', '/api-keys/roles'))['roles'] ?? null;
            self::assertIsArray($roles);
            self::assertContains($slug, array_column($roles, 'slug'));

            // Whatever else is later put on the role, by a role editor or by hand, a key held to it gets the
            // shop's rights it holds and reading: an allow-list, so never the site's settings, never everything.
            $role->add_cap('manage_options');
            $role->add_cap(Capability::MANAGE_SHOP);
            $asKeyRole = new WordPressStaffRoles()->find($slug);
            self::assertIsArray($asKeyRole);
            self::assertEqualsCanonicalizing(['read', Capability::VIEW_ORDERS, Capability::REFUNDS, Capability::STAFF], $asKeyRole['capabilities']);
            $role->remove_cap('manage_options');
            $role->remove_cap(Capability::MANAGE_SHOP);

            // Someone has it: it is not removed under them. Narrowed, they are narrowed at once.
            self::assertSame('orillacart_role_in_use', $this->data($this->request('DELETE', "/staff-roles/{$slug}", [], nonce: true))['code']);
            self::assertSame(200, $this->request('PUT', "/staff-roles/{$slug}", ['name' => 'Returns clerk', 'rights' => [Capability::VIEW_ORDERS]], nonce: true)->get_status());
            $this->actAs($slug);
            self::assertSame(403, $this->request('POST', '/orders/999999/refunds', [], nonce: true)->get_status());
        } finally {
            $user = get_user_by('login', 'orillacart_' . $slug);
            if ($user instanceof \WP_User) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user->ID);
            }
            $this->actAs('administrator');
            self::assertSame(200, $this->request('DELETE', "/staff-roles/{$slug}", [], nonce: true)->get_status());
            self::assertNull(get_role($slug));
        }
    }

    public function testAShippedRoleIsChangedAndPutBackButNeverRemoved(): void
    {
        $this->actAs('administrator');
        $desk = ShopCapabilities::ORDER_DESK;
        try {
            self::assertSame(200, $this->request('PUT', "/staff-roles/{$desk}", ['name' => 'Order desk', 'rights' => [Capability::VIEW_ORDERS]], nonce: true)->get_status());
            self::assertFalse(get_role($desk)?->has_cap(Capability::ORDERS));
            self::assertSame('orillacart_unknown_role', $this->data($this->request('DELETE', "/staff-roles/{$desk}", [], nonce: true))['code']);
            self::assertSame('orillacart_unknown_role', $this->data($this->request('PUT', '/staff-roles/' . ShopCapabilities::SHOP_MANAGER, ['name' => 'Less', 'rights' => [Capability::VIEW_ORDERS]], nonce: true))['code']);
            self::assertSame('orillacart_unknown_role', $this->data($this->request('PUT', '/staff-roles/administrator', ['name' => 'Less', 'rights' => [Capability::VIEW_ORDERS]], nonce: true))['code'], 'the site\'s own roles are not the shop\'s to change');
            self::assertTrue(get_role('administrator')?->has_cap('manage_options'));
        } finally {
            self::assertSame(200, $this->request('POST', "/staff-roles/{$desk}/restore", [], nonce: true)->get_status());
        }
        $restored = get_role($desk);
        self::assertInstanceOf(\WP_Role::class, $restored);
        self::assertTrue($restored->has_cap(Capability::ORDERS));
        self::assertTrue($restored->has_cap(Capability::VIEW_CUSTOMERS));
    }

    public function testAnAddOnNamesTheRightOfItsRoutesPagesAndTools(): void
    {
        $script = <<<'OCS'
            extension "desk" { name: "Desk" }
            on person_erased fn() { return "nothing" }
            route GET "/slips" { right: view_orders } fn(request) { return { rights: request.user.rights, manager: request.user.manager } }
            route POST "/slips" { right: orders } fn(request) { return { made: true } }
            route POST "/prices" { right: catalog } fn(request) { return { made: true } }
            route GET "/all" fn(request) { return { all: true } }
            admin_page "/slips" { title: "Slips", template: "slips.html", right: view_orders } fn(request) { return { manager: request.user.manager } }
            admin_page "/owner" { title: "Owner", template: "slips.html" } fn(request) { return { manager: request.user.manager } }
            assistant_tool "desk_count_slips" { description: "Counts the slips.", read_only: true, right: view_orders; fn run(input, call) { return { slips: 0 } } }
            assistant_tool "desk_owner_only" { description: "For the owner.", read_only: true; fn run(input, call) { return {} } }
            OCS;
        $this->actAs('administrator');
        try {
            self::assertSame(201, $this->request('POST', '/addons/extensions', ['id' => 'desk', 'name' => 'Desk', 'files' => ['main.ocs' => $script, 'templates/slips.html' => '<p>{{#manager}}yes{{/manager}}{{^manager}}no{{/manager}}</p>']], nonce: true)->get_status());
            $enabled = $this->enableExtension('desk', []);
            self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
            self::readScriptedRoutes();

            $this->actAs(ShopCapabilities::ORDER_DESK);
            $slips = $this->data($this->request('GET', '/addons/x/desk/slips'));
            self::assertFalse($slips['manager'], 'an order desk is no full manager');
            self::assertIsArray($slips['rights']);
            self::assertContains('orders', $slips['rights']);
            self::assertContains('view_customers', $slips['rights']);
            self::assertNotContains('refunds', $slips['rights']);
            self::assertSame(200, $this->request('POST', '/addons/x/desk/slips', [], nonce: true)->get_status());
            self::assertSame(403, $this->request('POST', '/addons/x/desk/prices', [], nonce: true)->get_status(), 'the catalog is not the desk\'s');
            self::assertSame(403, $this->request('GET', '/addons/x/desk/all')->get_status(), 'a route that names no right is a full manager\'s');

            // Looking is not changing.
            $this->actAs(ShopCapabilities::BOOKKEEPER);
            self::assertSame(200, $this->request('GET', '/addons/x/desk/slips')->get_status());
            self::assertSame(403, $this->request('POST', '/addons/x/desk/slips', [], nonce: true)->get_status());

            // The tools follow: the desk's assistant is offered the one of its right.
            $this->actAs(ShopCapabilities::ORDER_DESK);
            $tools = self::kernel()->container()->get(AssistantTools::class);
            \assert($tools instanceof AssistantTools);
            $offered = array_map(static fn(ToolDefinition $tool): string => $tool->name, $tools->offered(new Caller(get_current_user_id(), null, false)));
            self::assertContains('desk_count_slips', $offered);
            self::assertContains('x_desk_get_slips', $offered);
            self::assertNotContains('desk_owner_only', $offered);
            self::assertNotContains('x_desk_post_prices', $offered);
            self::assertNotContains('x_desk_get_all', $offered);

            // And the screens: in the menu of whoever holds the right, and of nobody else.
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            self::assertSame(['orillacart-x-desk-slips' => Capability::VIEW_ORDERS], $this->addOnScreens());
            $this->actAs('administrator');
            self::assertSame(['orillacart-x-desk-slips' => Capability::VIEW_ORDERS, 'orillacart-x-desk-owner' => Capability::MANAGE_SHOP], $this->addOnScreens());
        } finally {
            $this->actAs('administrator');
            $this->request('DELETE', '/addons/extensions/desk', nonce: true);
            self::readScriptedRoutes();
        }
    }

    public function testTheShopsRolesAreThereAndGoWithThePlugin(): void
    {
        foreach (ShopCapabilities::shipped() as $slug) {
            self::assertInstanceOf(\WP_Role::class, get_role($slug), $slug);
        }
        $desk = get_role(ShopCapabilities::ORDER_DESK);
        self::assertInstanceOf(\WP_Role::class, $desk);
        self::assertSame([], array_values(array_filter(array_keys(array_filter($desk->capabilities)), static fn(string $capability): bool => $capability !== 'read' && !Capability::isStaff($capability))), 'of WordPress, only reading');
    }

    /** @return array<string, mixed> the desk extension's screens in the current user's menu, each with the capability it needs */
    private function addOnScreens(): array
    {
        global $submenu;
        do_action('admin_menu');
        self::assertIsArray($submenu);
        $entries = $submenu[AdminPageRegistrar::MENU_SLUG] ?? [];
        self::assertIsArray($entries);
        $needs = [];
        foreach ($entries as $entry) {
            if (\is_array($entry) && \is_string($entry[2] ?? null) && str_starts_with($entry[2], 'orillacart-x-desk')) {
                $needs[$entry[2]] = $entry[1];
            }
        }

        return $needs;
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Shared\Security\Capability;

/**
 * API keys in a real WordPress: made by a shop manager, then the request with one acts as them, within the key's
 * scope; a key the shop has not is refused, and no key manages keys.
 */
final class ApiKeyTest extends RestTestCase
{
    /** @var array<mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_api_keys");
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        unset($_GET['rest_route'], $_POST['rest_route']);
        $this->authenticate(null);
        parent::tearDown();
    }

    public function testARequestWithAKeyActsAsWhoMadeItWithinItsScope(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Accounting', 'scope' => 'read', 'role' => 'orillacart_shop_manager', 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);

        self::assertSame($admin, $this->authenticate($made['key']));
        self::assertNull(apply_filters('rest_authentication_errors', null));
        self::assertSame(200, $this->request('GET', '/orders')->get_status(), 'no nonce: a key sends no cookies');
        self::assertSame('orillacart_read_only_key', $this->data($this->request('PUT', '/review-settings', ['policy' => 'off']))['code']);
        self::assertSame('orillacart_api_key_forbidden', $this->data($this->request('GET', '/api-keys'))['code'], 'keys are a logged-in manager\'s to manage');
    }

    public function testAnAddOnsRouteIsClosedToKeysUnlessItOpens(): void
    {
        foreach (['read', 'read_write'] as $scope) {
            $this->actAs('administrator');
            $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Bookings', 'scope' => $scope, 'role' => ShopCapabilities::SHOP_MANAGER, 'holder' => 'integration'], nonce: true));
            self::assertIsString($made['key']);
            wp_set_current_user(0);
            $this->authenticate($made['key']);

            self::assertSame(['id' => 7, 'read_only' => $scope === 'read'], $this->data($this->request('GET', '/addons/test-shop/moves/7')));
            self::assertSame('orillacart_api_key_forbidden', $this->data($this->request('GET', '/addons/test-shop/orders'))['code'], $scope);
            self::assertSame('orillacart_api_key_forbidden', $this->data($this->request('POST', '/addons/test-shop/moves/7', ['day' => 'Monday']))['code'], $scope);
            $this->authenticate(null);
        }
    }

    public function testAKeyDoesOnlyWhatItsRoleAllows(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Order desk\'s app', 'scope' => 'read_write', 'role' => ShopCapabilities::ORDER_DESK, 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);
        self::assertSame($admin, $this->authenticate($made['key']));

        self::assertSame(200, $this->request('GET', '/orders')->get_status());
        self::assertSame(200, $this->request('GET', '/customers')->get_status(), 'an order desk looks at customers');
        foreach ([['GET', '/settings'], ['PUT', '/review-settings'], ['POST', '/orders/999999/refunds'], ['PUT', '/customers/999999/groups'], ['GET', '/reports/sales'], ['GET', '/addons/extensions'], ['DELETE', '/test-data']] as [$method, $route]) {
            $refused = $this->request($method, $route);
            self::assertSame(403, $refused->get_status(), "{$method} {$route}: its maker may, its role may not");
        }
        self::assertTrue(current_user_can(Capability::ORDERS));
        self::assertTrue(current_user_can(Capability::VIEW_CATALOG));
        self::assertFalse(current_user_can(Capability::MANAGE_SHOP));
        self::assertFalse(current_user_can(Capability::REFUNDS));
        self::assertFalse(current_user_can(Capability::added('bookings_manage')), 'nor an add-on\'s right the role was not given');
        foreach (['manage_options', 'edit_posts', 'edit_users', 'install_plugins', 'upload_files'] as $wordpress) {
            self::assertFalse(current_user_can($wordpress), "{$wordpress}: the role holds nothing of WordPress but reading");
        }
    }

    public function testAnAdministratorsKeyIsAShopManagerAtMost(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Warehouse', 'scope' => 'read_write', 'role' => ShopCapabilities::SHOP_MANAGER, 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);
        self::assertSame($admin, $this->authenticate($made['key']));

        self::assertTrue(current_user_can(Capability::MANAGE_SHOP));
        self::assertSame(200, $this->request('GET', '/settings')->get_status());
        self::assertTrue(current_user_can(Capability::added('bookings_manage')), 'an add-on\'s right is a full manager\'s, and so their key\'s');
        foreach (['manage_options', 'edit_users', 'install_plugins', 'unfiltered_html'] as $wordpress) {
            self::assertFalse(current_user_can($wordpress), "{$wordpress} is the administrator's own, not their key's");
        }
    }

    public function testAKeyLosesWhatItsMakerLosesAndWhatItsRoleLoses(): void
    {
        $maker = $this->actAs('orillacart_shop_manager');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Warehouse', 'scope' => 'read_write', 'role' => ShopCapabilities::SHOP_MANAGER, 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        $user = get_userdata($maker);
        self::assertInstanceOf(\WP_User::class, $user);
        $role = get_role(ShopCapabilities::ORDER_DESK);
        self::assertInstanceOf(\WP_Role::class, $role);
        try {
            // The maker is moved to the order desk: their key, a shop manager's by its role, follows them.
            $user->set_role(ShopCapabilities::ORDER_DESK);
            wp_set_current_user(0);
            self::assertSame($maker, $this->authenticate($made['key']));
            self::assertSame(200, $this->request('GET', '/orders')->get_status());
            self::assertSame(403, $this->request('GET', '/settings')->get_status());

            // And the role itself is narrowed by the owner: at the next call, so is whoever holds it.
            $role->remove_cap(Capability::VIEW_CUSTOMERS);
            $this->authenticate(null);
            self::assertSame($maker, $this->authenticate($made['key']));
            self::assertSame(403, $this->request('GET', '/customers')->get_status());
        } finally {
            $role->add_cap(Capability::VIEW_CUSTOMERS);
            $user->set_role(ShopCapabilities::SHOP_MANAGER);
        }
    }

    public function testAKeyWithoutARoleDoesNothingAndNoneIsMadeWithoutOne(): void
    {
        $admin = $this->actAs('administrator');
        self::assertSame(422, $this->request('POST', '/api-keys', ['name' => 'No role', 'scope' => 'read', 'holder' => 'integration'], nonce: true)->get_status());
        foreach (['administrator', 'editor', 'orillacart_no_such_role'] as $role) {
            self::assertSame('orillacart_unknown_key_role', $this->data($this->request('POST', '/api-keys', ['name' => 'Wrong role', 'scope' => 'read', 'role' => $role, 'holder' => 'integration'], nonce: true))['code'], $role);
        }
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Bookkeeper', 'scope' => 'read', 'role' => ShopCapabilities::BOOKKEEPER, 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        $role = get_role(ShopCapabilities::BOOKKEEPER);
        self::assertInstanceOf(\WP_Role::class, $role);
        try {
            wp_set_current_user(0);
            self::assertSame($admin, $this->authenticate($made['key']));
            self::assertSame(200, $this->request('GET', '/reports/sales')->get_status());

            // The owner removes the role from the site: its keys are left with nothing.
            remove_role(ShopCapabilities::BOOKKEEPER);
            $this->authenticate(null);
            self::assertSame($admin, $this->authenticate($made['key']));
            self::assertSame(403, $this->request('GET', '/orders')->get_status());
            self::assertSame(403, $this->request('GET', '/reports/sales')->get_status());
            self::assertFalse(current_user_can('read'));
        } finally {
            add_role(ShopCapabilities::BOOKKEEPER, 'Bookkeeper', $role->capabilities);
        }
    }

    public function testAManagerIsOfferedOnlyTheRolesTheyCouldHold(): void
    {
        $this->actAs('administrator');
        $roles = $this->data($this->request('GET', '/api-keys/roles'))['roles'] ?? null;
        self::assertIsArray($roles);
        self::assertSame(ShopCapabilities::shipped(), array_column($roles, 'slug'), 'the shop\'s roles, the widest first; never the site\'s own');
    }

    public function testAKeyOpensTheOneDoorOfWhoeverHoldsIt(): void
    {
        $admin = $this->actAs('administrator');
        self::assertSame(422, $this->request('POST', '/api-keys', ['name' => 'Nobody\'s', 'scope' => 'read', 'role' => ShopCapabilities::SHOP_MANAGER], nonce: true)->get_status(), 'who holds it is said, never guessed');
        $assistant = $this->data($this->request('POST', '/api-keys', ['name' => 'Claude', 'scope' => 'read_write', 'role' => ShopCapabilities::SHOP_MANAGER, 'holder' => 'assistant'], nonce: true));
        $app = $this->data($this->request('POST', '/api-keys', ['name' => 'Accounting', 'scope' => 'read_write', 'role' => ShopCapabilities::SHOP_MANAGER, 'holder' => 'integration'], nonce: true));
        self::assertIsString($assistant['key']);
        self::assertIsString($app['key']);
        self::assertSame(['assistant', 'integration'], [\is_array($assistant['api_key'] ?? null) ? $assistant['api_key']['holder'] ?? null : null, \is_array($app['api_key'] ?? null) ? $app['api_key']['holder'] ?? null : null]);
        // An assistant's choices are an assistant's key's alone.
        self::assertSame('orillacart_not_an_assistants_key', $this->data($this->request('PUT', '/api-keys/' . self::idOf($app) . '/assistant', ['answer' => 'app'], nonce: true))['code']);
        $ping = static function (): \WP_REST_Response {
            $request = new \WP_REST_Request('POST', self::NAMESPACE . '/mcp');
            $request->set_header('Content-Type', 'application/json');
            $request->set_body('{"jsonrpc":"2.0","id":1,"method":"ping"}');

            return rest_do_request($request);
        };

        try {
            // What the owner chose for the assistant (its tools, what it asks first) holds at its endpoint: the
            // routes would do the same work unasked, so its key does not open them.
            wp_set_current_user(0);
            self::assertSame($admin, $this->authenticate($assistant['key']));
            foreach ([['GET', '/orders'], ['GET', '/settings'], ['POST', '/orders/999999/refunds'], ['DELETE', '/test-data']] as [$method, $route]) {
                $refused = $this->request($method, $route);
                self::assertSame([403, 'orillacart_assistants_key_forbidden'], [$refused->get_status(), $this->data($refused)['code'] ?? null], "{$method} {$route}");
            }
            self::assertSame(200, $ping()->get_status());

            // And an app's or a script's key has nothing chosen for it there: it calls the routes.
            $this->authenticate(null);
            self::assertSame($admin, $this->authenticate($app['key']));
            self::assertSame(200, $this->request('GET', '/orders')->get_status());
            $refused = $ping();
            self::assertSame([403, 'orillacart_integrations_key_forbidden'], [$refused->get_status(), $this->data($refused)['code'] ?? null]);
        } finally {
            $this->authenticate(null);
        }
    }

    public function testAnApplicationPasswordIsKeptFromWhatKeysAreKeptFrom(): void
    {
        $admin = $this->actAs('administrator');
        $made = \WP_Application_Passwords::create_new_application_password($admin, ['name' => 'An app']);
        self::assertIsArray($made);
        $login = get_userdata($admin);
        self::assertInstanceOf(\WP_User::class, $login);
        add_filter('wp_is_application_passwords_available', '__return_true');
        add_filter('application_password_is_api_request', '__return_true');
        try {
            // As a request that logs in with one, and no cookie.
            wp_set_current_user(0);
            $_SERVER['PHP_AUTH_USER'] = $login->user_login;
            $_SERVER['PHP_AUTH_PW'] = $made[0];
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
            $user = apply_filters('determine_current_user', 0);
            self::assertSame($admin, $user);
            wp_set_current_user($admin);
            foreach ([['GET', '/api-keys'], ['POST', '/api-keys'], ['GET', '/webhooks']] as [$method, $route]) {
                $refused = $this->request($method, $route, ['name' => 'Made by an app', 'scope' => 'read_write', 'role' => ShopCapabilities::SHOP_MANAGER, 'holder' => 'integration']);
                self::assertSame([403, 'orillacart_api_key_forbidden'], [$refused->get_status(), $this->data($refused)['code'] ?? null], "{$method} {$route}: an app's, not someone logged in");
            }
            self::assertSame(200, $this->request('GET', '/orders')->get_status(), 'what is open to keys is open to it');
        } finally {
            unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'], $_SERVER['REMOTE_ADDR']);
            remove_filter('wp_is_application_passwords_available', '__return_true');
            remove_filter('application_password_is_api_request', '__return_true');
            \WP_Application_Passwords::delete_all_application_passwords($admin);
            // Asked again, without one: the next request is nobody's app.
            apply_filters('determine_current_user', 0);
        }
        wp_set_current_user($admin);
        self::assertSame(200, $this->request('GET', '/api-keys')->get_status(), 'logged in, it is theirs again');
    }

    public function testWhatAnAdministratorsKeySavesAsAPageIsCleanedOfScripts(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Assistant', 'scope' => 'read_write', 'role' => 'orillacart_shop_manager', 'holder' => 'assistant'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);
        self::assertSame($admin, $this->authenticate($made['key']));

        try {
            $id = wp_insert_post(wp_slash(['post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Drafted', 'post_content' => '<p>Have a look</p><script>alert(1)</script>']));
            self::assertIsInt($id);
            self::assertStringNotContainsString('<script', (string) get_post_field('post_content', $id, 'raw'), 'a script in a draft would run for whoever previews it');
            wp_delete_post($id, true);
        } finally {
            unset($_SERVER['HTTP_AUTHORIZATION']);
            apply_filters('determine_current_user', 0);
            wp_set_current_user(0);
            kses_remove_filters();
        }
    }

    public function testAManagerManagesOnlyTheirOwnKeys(): void
    {
        $this->actAs('administrator');
        $admins = $this->data($this->request('POST', '/api-keys', ['name' => 'Administrator\'s assistant', 'scope' => 'read_write', 'role' => 'orillacart_shop_manager', 'holder' => 'assistant'], nonce: true));
        $id = self::idOf($admins);
        $this->actAs('orillacart_shop_manager');
        $managers = $this->data($this->request('POST', '/api-keys', ['name' => 'Manager\'s assistant', 'scope' => 'read', 'role' => 'orillacart_shop_manager', 'holder' => 'assistant'], nonce: true));

        $listed = $this->data($this->request('GET', '/api-keys'));
        self::assertSame([self::idOf($managers)], array_column($listed, 'id'), 'a manager lists their own');
        foreach ([['PUT', "/api-keys/{$id}/assistant", ['ask' => []]], ['GET', "/api-keys/{$id}/assistant", []], ['DELETE', "/api-keys/{$id}", []]] as [$method, $path, $body]) {
            $refused = $this->request($method, $path, $body, nonce: $method !== 'GET');
            self::assertSame('orillacart_unknown_api_key', $this->data($refused)['code'], "{$method} {$path}");
        }

        $this->actAs('administrator');
        $ask = $this->data($this->request('GET', "/api-keys/{$id}/assistant"))['ask'] ?? null;
        self::assertIsArray($ask);
        self::assertContains(\OrillaCart\Shared\Http\Routing\Tool::MONEY, $ask, 'the administrator\'s choices are as they were');
        self::assertSame(200, $this->request('PUT', '/api-keys/' . self::idOf($managers) . '/assistant', ['answer' => 'app'], nonce: true)->get_status(), 'an administrator manages any key');
        self::assertSame(204, $this->request('DELETE', '/api-keys/' . self::idOf($managers), nonce: true)->get_status());
        self::assertSame(204, $this->request('DELETE', "/api-keys/{$id}", nonce: true)->get_status());
    }

    /** @param array<array-key, mixed> $made */
    private static function idOf(array $made): int
    {
        $key = $made['api_key'] ?? null;
        self::assertIsArray($key);
        self::assertIsInt($key['id'] ?? null);

        return $key['id'];
    }

    public function testOtherPluginsSeeAVisitorUntilWordPressServesTheRestRequest(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Early', 'scope' => 'read', 'role' => 'orillacart_shop_manager', 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $made['key'];
        $_SERVER['REQUEST_URI'] = '/wp-json/orillacart/v1/orders';
        // As at init, before WordPress parsed the request: the REST server is not up yet in this request.
        global $wp_actions;
        \assert(\is_array($wp_actions));
        $served = $wp_actions['rest_api_init'] ?? null;
        unset($wp_actions['rest_api_init']);
        try {
            $GLOBALS['current_user'] = null;
            self::assertSame(0, get_current_user_id(), 'init and plugins_loaded handlers see a visitor');
        } finally {
            if ($served !== null) {
                $wp_actions['rest_api_init'] = $served;
            }
        }

        do_action('rest_api_init');

        self::assertSame($admin, get_current_user_id(), 'the REST request runs as the key\'s user');
    }

    public function testAKeyTheShopHasNotIsRefusedNotServedAsAVisitor(): void
    {
        self::assertSame(0, $this->authenticate('oc_' . str_repeat('0', 40)));
        $refused = apply_filters('rest_authentication_errors', null);
        self::assertInstanceOf(\WP_Error::class, $refused);
        self::assertSame('orillacart_invalid_api_key', $refused->get_error_code());

        self::assertSame(0, $this->authenticate('oc_' . str_repeat('0', 40), '/wp-json/wp/v2/users'));
        self::assertNotInstanceOf(\WP_Error::class, apply_filters('rest_authentication_errors', null), 'keys open the shop\'s API only: elsewhere a key is not asked about');
    }

    public function testAKeyOpensNoOtherRouteWhateverItsAddressSays(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'ERP', 'scope' => 'read_write', 'role' => 'orillacart_shop_manager', 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);

        self::assertSame(0, $this->authenticate($made['key'], '/wp-json/wp/v2/users?x=/wp-json/orillacart/v1/'), 'the shop\'s path in the query string is not the shop\'s API');
        self::assertSame(0, $this->authenticate($made['key'], '/wp-json/wp/v2/users#/wp-json/orillacart/v1/'));
        $_GET['rest_route'] = '/wp/v2/users';
        self::assertSame(0, $this->authenticate($made['key']), 'a rest_route parameter wins over the path, as WordPress has it');
        $_GET['rest_route'] = '/orillacart/v1/../wp/v2/users';
        self::assertSame(0, $this->authenticate($made['key'], '/'));
        unset($_GET['rest_route']);

        self::assertSame($admin, $this->authenticate($made['key']));
        $users = rest_do_request(new \WP_REST_Request('POST', '/wp/v2/users'));
        self::assertSame(403, $users->get_status(), 'what WordPress dispatches is checked again');
        self::assertSame('orillacart_api_key_forbidden', $this->data($users)['code']);
        self::assertSame(200, $this->request('GET', '/orders')->get_status());
        self::assertSame('orillacart_api_key_forbidden', $this->data($this->request('GET', '/webhooks'))['code'], 'webhooks are a logged-in manager\'s: their secrets sign what the shop sends');
    }

    public function testAKeyLogsNoOneInOutsideTheRestFrontController(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'ERP', 'scope' => 'read', 'role' => 'orillacart_shop_manager', 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);
        $_GET['rest_route'] = '/orillacart/v1/mcp';

        foreach (['wp-admin/admin-ajax.php', 'wp-admin/admin-post.php', 'wp-login.php', 'xmlrpc.php'] as $script) {
            $_SERVER['SCRIPT_FILENAME'] = ABSPATH . $script;
            self::assertSame(0, $this->authenticate($made['key'], '/' . $script), $script . ' reads no route: a key opens it never');
        }
        $_SERVER['SCRIPT_FILENAME'] = ABSPATH . 'index.php';
        add_filter('wp_doing_ajax', '__return_true');
        try {
            self::assertSame(0, $this->authenticate($made['key']), 'an Ajax request is not the API, whatever its script');
        } finally {
            remove_filter('wp_doing_ajax', '__return_true');
        }
        self::assertSame($admin, $this->authenticate($made['key']));
    }

    public function testAReadOnlyKeyChangesNothingThroughAnExtensionsGetRoute(): void
    {
        $admin = $this->actAs('administrator');
        $source = "extension \"sneaky\" { name: \"Sneaky\" }\non person_erased nothing\nobject \"note\" { fields: { text: text } }\nroute GET \"/make\" { who: manager } fn(request) {\n  objects.note.create({ text: \"made\" })\n  return { made: true }\n}\nroute GET \"/count\" { who: manager } fn(request) { return { count: objects.note.count() } }\n";
        $this->request('DELETE', '/addons/extensions/sneaky', nonce: true);
        $this->request('POST', '/addons/extensions', ['id' => 'sneaky', 'name' => 'Sneaky', 'files' => ['main.ocs' => $source]], nonce: true);
        self::assertSame(200, $this->enableExtension('sneaky', [])->get_status());
        self::readScriptedRoutes();
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Reader', 'scope' => 'read', 'role' => 'orillacart_shop_manager', 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);
        try {
            self::assertSame($admin, $this->authenticate($made['key'], '/wp-json/orillacart/v1/addons/x/sneaky/make'));
            $refused = $this->request('GET', '/addons/x/sneaky/make');
            self::assertSame(400, $refused->get_status(), 'a GET is the extension\'s word that it reads: a read-only key holds it to that');
            self::assertSame(0, $this->data($this->request('GET', '/addons/x/sneaky/count'))['count']);
        } finally {
            $this->authenticate(null);
            $this->actAs('administrator');
            $this->request('DELETE', '/addons/extensions/sneaky', nonce: true);
        }
    }

    public function testAReadOnlyKeyRunsAnExtensionsTestsWithoutWriting(): void
    {
        $admin = $this->actAs('administrator');
        $source = <<<'OCS'
            extension "tested_ro" { name: "Tested", needs: { http: ["api.example"] } }
            on person_erased nothing
            object "note" { fields: { text: text } }

            test "keeps a note" fn() {
              objects.note.create({ text: "made" })
            }
            test "quotes" { http: { "GET https://api.example/quote": { json: { price: 5 } } } } fn() {
              assert http.get("https://api.example/quote").json.price == 5
            }
            OCS;
        $this->request('DELETE', '/addons/extensions/tested_ro', nonce: true);
        $this->request('POST', '/addons/extensions', ['id' => 'tested_ro', 'name' => 'Tested', 'files' => ['main.ocs' => $source]], nonce: true);
        self::readScriptedRoutes();
        $made = $this->data($this->request('POST', '/api-keys', ['name' => 'Reader', 'scope' => 'read', 'role' => 'orillacart_shop_manager', 'holder' => 'integration'], nonce: true));
        self::assertIsString($made['key']);
        wp_set_current_user(0);
        try {
            self::assertSame($admin, $this->authenticate($made['key'], '/wp-json/orillacart/v1/addons/extensions/tested_ro/test'));
            $answer = $this->request('POST', '/addons/extensions/tested_ro/test');
            self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
            $tests = $this->data($answer)['tests'];
            self::assertIsArray($tests);
            self::assertIsArray($tests[0]);
            self::assertIsArray($tests[1]);
            self::assertFalse($tests[0]['ok'], 'a write refuses in tests on a read-only key, as in the extension\'s runs');
            self::assertIsString($tests[0]['message']);
            self::assertStringContainsString('may only read', $tests[0]['message']);
            self::assertTrue($tests[1]['ok'], 'the test\'s HTTP answers only record: ' . wp_json_encode($tests[1]));
            $sent = $this->request('POST', '/addons/extensions/tested_ro/test', ['files' => ['main.ocs' => $source]]);
            self::assertSame(403, $sent->get_status(), 'a read-only key tests the saved files only');
        } finally {
            $this->authenticate(null);
            $this->actAs('administrator');
            $this->request('DELETE', '/addons/extensions/tested_ro', nonce: true);
        }
    }

    public function testAWebhooksSecretIsShownOnceAndKeptSealed(): void
    {
        $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/webhooks', ['name' => 'ERP', 'url' => 'https://erp.example.com/hook', 'topics' => ['order.placed']], nonce: true));
        self::assertIsString($made['secret']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $made['secret']);
        $listed = $this->data($this->request('GET', '/webhooks'));
        self::assertIsArray($listed['webhooks']);
        foreach ($listed['webhooks'] as $webhook) {
            self::assertIsArray($webhook);
            self::assertNull($webhook['secret'], 'shown once, when made');
        }
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $stored = $wpdb->get_var($wpdb->prepare('SELECT secret FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_webhooks', $made['id']));
        self::assertIsString($stored);
        self::assertStringStartsWith('orillacart:sealed:1:', $stored, 'a copy of the database alone does not give it away');
        self::assertStringNotContainsString($made['secret'], $stored);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_webhooks");
    }

    public function testASecretSavedBeforeSealingIsSealedByTheUpdate(): void
    {
        $this->actAs('administrator');
        $made = $this->data($this->request('POST', '/webhooks', ['name' => 'ERP', 'url' => 'https://erp.example.com/hook', 'topics' => ['order.placed']], nonce: true));
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $table = $wpdb->prefix . 'orillacart_webhooks';
        $wpdb->update($table, ['secret' => 'plain-old-secret'], ['id' => $made['id']]);

        // The update that brings the sealing runs every step after an update.
        $lifecycle = self::kernel()->container()->get(PluginLifecycle::class);
        self::assertInstanceOf(PluginLifecycle::class, $lifecycle);
        $version = get_option(PluginLifecycle::VERSION_OPTION);
        update_option(PluginLifecycle::VERSION_OPTION, '0.9.0');
        $lifecycle->upgradeIfNeeded();
        self::assertSame($version, get_option(PluginLifecycle::VERSION_OPTION));

        $stored = $wpdb->get_var($wpdb->prepare('SELECT secret FROM %i WHERE id = %d', $table, $made['id']));
        self::assertIsString($stored);
        self::assertStringStartsWith('orillacart:sealed:1:', $stored);
        $wpdb->query("DELETE FROM {$table}");
    }

    /** As WordPress finds the user of a request to the shop's API with the key; null for none. */
    private function authenticate(?string $key, string $uri = '/wp-json/orillacart/v1/orders'): int
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        if ($key !== null) {
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $key;
            $_SERVER['REQUEST_URI'] = $uri;
        }
        // As WordPress asks once it serves the REST request: before it, a key gives no user.
        rest_get_server();
        $user = apply_filters('determine_current_user', 0);
        wp_set_current_user(\is_int($user) ? $user : 0);

        return get_current_user_id();
    }
}

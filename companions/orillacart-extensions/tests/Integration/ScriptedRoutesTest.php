<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Assistant\Application\AssistantTools;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Extension\Shop;
use OrillaCart\Platform\I18n\ShopMoneyText;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Tests\Integration\AtOnce;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Platform\WordPress\Extensions\ShopMenuScreens;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/**
 * Design 56: an extension's routes through the shop's REST pipeline, its pages on a block, its templates in
 * slots and its screens in the admin; design 83: its templates print what the script prepared, and nothing of its
 * code reaches the shop's pages.
 */
final class ScriptedRoutesTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "pages" {
          name: "Pages"
          needs: { assets: serve, embed: ["tiles.example"] }
        }
        on person_erased nothing
        route GET "/hello/{name}" { who: public } fn(request) {
          if request.query.maps ?? null { return { none: {}, by_row: { 0: "a", 1: "b" }, list: ["a"], empty: [] } }
          return { hello: request.params.name, q: request.query.x ?? null, path: request.path }
        }
        route POST "/echo" { who: manager } fn(request) {
          return respond.json({ got: request.body, manager: request.user.manager }, 201)
        }
        route GET "/away" { who: public } fn(request) { return respond.redirect("/thanks?from=away", 307) }
        route GET "/nope" { who: public } fn(request) { return respond.error(418, "No tea.") }
        route GET "/mine" { who: account } fn(request) { return { id: request.user.id } }
        route POST "/vote" { who: public } fn(request) { return { voted: true } }
        route POST "/code" { who: public, limit: 2 } fn(request) { return { tried: request.body.code ?? "" } }
        route POST "/told" { who: server, limit: 2, headers: ["x-acme-signature"] } fn(request) { return { signed: request.headers["x-acme-signature"] ?? "", sent: request.raw, user: request.user.id } }
        route POST "/hook" { who: public, limit: none } fn(request) { return { got: true } }
        route GET "/listed" { who: public, cache: 60 } fn(request) { return { colour: request.query.colour ?? [], at: time.now(), who: request.user.id } }
        route GET "/page" { who: public } fn(request) { return respond.html("hello.html", { who: "Ada", total: money("12.5"), lines: [{ price: money("3") }] }) }
        route GET "/boom" { who: public } fn(request) { fail refused("Not today.") }
        route GET "/broken" { who: public } fn(request) { let x = 1 / 0 }
        page "/support" { template: "support.html" } fn(request) {
          return { tickets: ["one", "two"], from: request.query.from ?? "nowhere" }
        }
        page "/framed" { template: "support.html", assets: ["admin.js"] } fn(request) { return { tickets: [], from: request.query.country } }
        page "/endless" { template: "support.html" } fn(request) { return { tickets: endless() } }
        fn endless() {
          let all = ["one"]
          for i in 1..40 { all = [all, all] }
          return all
        }
        page "/refuses" { template: "support.html" } fn(request) { fail refused("We do not deliver to " ~ request.query.country) }
        slot "product_after_details" { template: "note.html" } fn(context) { return { label: "Shelf A" } }
        slot "cart_after_totals" { template: "note.html" } fn(context) { return { label: endless() } }
        slot "cart_after" { template: "plain.html" }
        slot "cart_before" { template: "pictures.html" } fn(context) { return { from: ["https://tiles.example/1.png", "https://evil.example/1.png?e=ada", "/2.png"] } }
        admin_page "/tickets" { title: "Tickets", template: "admin.html", assets: ["admin.js", "admin.css"] } fn(request) {
          return { open: 3, manager: request.user.manager, state: request.query.state ?? "all" }
        }
        admin_page "/broken" { title: "Broken<img src=x onerror=go()>", template: "admin.html" } fn(request) { fail refused("Not for you.") }
        OCS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        foreach ($this->rows($this->data($this->request('GET', '/addons/extensions'))['extensions']) as $existing) {
            $this->request('DELETE', '/addons/extensions/' . (\is_string($existing['id'] ?? null) ? $existing['id'] : ''), nonce: true);
        }
        $this->request('POST', '/addons/extensions', ['id' => 'pages', 'name' => 'Pages', 'files' => [
            'main.ocs' => self::SCRIPT,
            'templates/hello.html' => '<p>Hello {{ who }} {{ total }}{{#lines}} {{ price }}{{/lines}}</p>',
            'templates/support.html' => '<ul>{{#tickets}}<li>{{ . }}</li>{{/tickets}}</ul><em>{{ from }}</em>',
            'templates/note.html' => '<span class="note">{{ label }} in {{ slot }}</span>',
            'templates/admin.html' => '<p class="tickets">{{ open }} open, {{ state }}, manager {{#manager}}yes{{/manager}}{{^manager}}no{{/manager}}</p>',
            'assets/admin.js' => 'console.log("admin")',
            'assets/admin.css' => '.tickets { color: green }',
            'templates/plain.html' => '<i>{{ slot }}</i>',
            'templates/pictures.html' => '{{#from}}<img src="{{ . }}">{{/from}}',
            'assets/note.css' => '.note { color: red }',
        ]], nonce: true);
        $enabled = $this->enableExtension('pages', ['assets', 'embed:tiles.example']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
        self::readScriptedRoutes();
    }

    /** PLAN 1363: pages opened together while an extension fails; none lost its extensions, and it goes on. */
    public function testFailuresAtTheSameMomentDisturbNothing(): void
    {
        $answers = AtOnce::together(...array_fill(0, 4, AtOnce::request('GET', '/addons/x/pages/broken', user: get_current_user_id())));

        self::assertStringNotContainsString('changed meanwhile', (string) wp_json_encode($answers));
        $package = $this->data($this->request('GET', '/addons/extensions/pages'));
        self::assertSame(['enabled', ['route GET /broken']], [$package['state'] ?? null, self::failed($package)], (string) wp_json_encode($answers));
    }

    /** A webhook comes from a server, which has no nonce: before `who: server` every one was refused. */
    public function testAnotherServerCallsWithoutANonceForNobodyAndIsCounted(): void
    {
        self::assertSame(403, $this->request('POST', '/addons/x/pages/vote')->get_status(), 'a visitor\'s page has one');
        wp_set_current_user(0);
        $told = fn(): \WP_REST_Response => $this->request('POST', '/addons/x/pages/told', ['paid' => true]);

        self::assertSame(['signed' => '', 'sent' => '{"paid":true}', 'user' => null], $this->data($told()));
        $told();
        self::assertSame(429, $told()->get_status());
    }

    public function testManagerRoutesAreTheAssistantsTools(): void
    {
        $tools = self::kernel()->container()->get(AssistantTools::class);
        \assert($tools instanceof AssistantTools);
        $caller = new Caller(get_current_user_id(), null, false);
        $offered = [];
        foreach ($tools->offered($caller) as $tool) {
            $offered[$tool->name] = $tool;
        }
        self::assertArrayHasKey('x_pages_post_echo', $offered, 'the manager route; public and account routes make no tool');
        self::assertArrayNotHasKey('x_pages_get_hello_name', $offered);
        self::assertSame(['x pages', false, true, 'POST /echo of the extension "Pages".'], [$offered['x_pages_post_echo']->area, $offered['x_pages_post_echo']->readOnly, $offered['x_pages_post_echo']->addOn, $offered['x_pages_post_echo']->description]);
        self::assertSame(Tool::CHANGES, $offered['x_pages_post_echo']->risk, 'a route that changes something and names no risk waits for the owner\'s yes');

        $outcome = $tools->call('x_pages_post_echo', ['body' => ['a' => 1]], $caller);
        self::assertNotNull($outcome);
        self::assertSame(['got' => ['a' => 1], 'manager' => true], $outcome->data);
        $readOnly = $tools->call('x_pages_post_echo', ['body' => []], new Caller(get_current_user_id(), null, true));
        self::assertTrue($readOnly === null || $readOnly->isError(), 'a read-only key cannot change the shop through an extension');
    }

    public function testRoutesAnswerThroughTheShopsPipeline(): void
    {
        wp_set_current_user(0);
        $hello = $this->request('GET', '/addons/x/pages/hello/ada?x=1');
        self::assertSame(200, $hello->get_status(), (string) wp_json_encode($hello->get_data()));
        self::assertSame(['hello' => 'ada', 'q' => '1', 'path' => 'pages/hello/{name}'], $this->data($hello));
        // A map in the answer is a map on the wire, whatever its keys; a list a list.
        self::assertSame('{"none":{},"by_row":{"0":"a","1":"b"},"list":["a"],"empty":[]}', wp_json_encode($this->request('GET', '/addons/x/pages/hello/ada?maps=1')->get_data()));

        self::assertSame(401, $this->request('GET', '/addons/x/pages/mine')->get_status(), 'an account route asks a guest to log in');
        self::assertSame(401, $this->request('POST', '/addons/x/pages/echo', ['a' => 1])->get_status(), 'a manager route refuses a guest');

        $away = $this->request('GET', '/addons/x/pages/away');
        self::assertSame(307, $away->get_status(), 'the status the script asked for');
        self::assertSame('/thanks?from=away', $away->get_headers()['Location'] ?? null, 'a path of the site; another host is refused (RespondRedirectTest)');

        $nope = $this->request('GET', '/addons/x/pages/nope');
        self::assertSame([418, 'No tea.'], [$nope->get_status(), $this->data($nope)['message']]);
        $boom = $this->request('GET', '/addons/x/pages/boom');
        self::assertSame([400, 'Not today.'], [$boom->get_status(), $this->data($boom)['message']]);

        $page = $this->request('GET', '/addons/x/pages/page');
        self::assertSame(200, $page->get_status());
        self::assertSame(['html' => $this->hello()], $this->data($page), 'the template as JSON; money as the shop writes prices, in a section too');

        $this->actAs('administrator');
        $echo = $this->request('POST', '/addons/x/pages/echo', ['a' => 1], nonce: true);
        self::assertSame(201, $echo->get_status(), (string) wp_json_encode($echo->get_data()));
        self::assertSame(['got' => ['a' => 1], 'manager' => true], $this->data($echo));
        $mine = $this->request('GET', '/addons/x/pages/mine');
        self::assertSame(get_current_user_id(), $this->data($mine)['id']);
        // A script with the manager's nonce would follow it to /wp-json/wp/v2/users as the manager (PLAN 958).
        $sent = $this->request('GET', '/addons/x/pages/away', nonce: true);
        self::assertSame(409, $sent->get_status(), 'a signed-in caller is not sent on');
        self::assertArrayNotHasKey('Location', $sent->get_headers());
    }

    public function testOnlyAVisitorsFormsAreCountedEachExtensionsApartAndARoutesOwnAlone(): void
    {
        $limits = static fn(array $limits): array => ['addon:extension_public' => [2, 600]] + $limits;
        add_filter('orillacart_rate_limits', $limits);
        $address = $_SERVER['REMOTE_ADDR'] ?? null;
        try {
            $this->request('POST', '/addons/extensions', ['id' => 'second', 'name' => 'Second', 'files' => [
                'main.ocs' => "extension \"second\" { name: \"Second\" }\non person_erased nothing\nroute POST \"/vote\" { who: public } fn(request) { return { ok: true } }\n",
            ]], nonce: true);
            self::assertSame(200, $this->enableExtension('second', [])->get_status());
            self::readScriptedRoutes();

            // A manager calls as often as the work needs: signed-in callers are not counted.
            for ($i = 0; $i < 5; ++$i) {
                self::assertSame(201, $this->request('POST', '/addons/x/pages/echo', ['n' => $i], nonce: true)->get_status());
            }

            // A visitor's forms are, by address, and each extension's apart; reads are not.
            wp_set_current_user(0);
            $_SERVER['REMOTE_ADDR'] = self::someAddress();
            for ($i = 0; $i < 5; ++$i) {
                self::assertSame(200, $this->request('GET', '/addons/x/pages/hello/v' . $i)->get_status(), 'a read is never counted');
            }
            foreach ([1, 2] as $n) {
                self::assertSame(200, $this->request('POST', '/addons/x/pages/vote', ['n' => $n], nonce: true)->get_status());
            }
            $away = $this->request('POST', '/addons/x/pages/vote', ['n' => 3], nonce: true);
            self::assertSame(429, $away->get_status(), (string) wp_json_encode($away->get_data()));
            $data = $this->data($away);
            self::assertSame('orillacart_too_many_requests', $data['code'] ?? null);
            $details = $data['data'] ?? null;
            self::assertIsArray($details);
            $wait = $details['retry_after'] ?? null;
            self::assertIsInt($wait);
            self::assertGreaterThan(0, $wait);
            self::assertSame((string) $wait, self::text($away->get_headers()['Retry-After'] ?? null), 'the header says it too');
            self::assertSame(200, $this->request('POST', '/addons/x/second/vote', nonce: true)->get_status(), 'another extension counts its own');
            self::assertSame(200, $this->request('POST', '/addons/x/pages/hook', nonce: true)->get_status(), 'limit: none');

            // A route's own limit counts it alone, whatever the extension's.
            $_SERVER['REMOTE_ADDR'] = self::someAddress();
            foreach (['a', 'b'] as $code) {
                self::assertSame(200, $this->request('POST', '/addons/x/pages/code', ['code' => $code], nonce: true)->get_status());
            }
            self::assertSame(429, $this->request('POST', '/addons/x/pages/code', ['code' => 'c'], nonce: true)->get_status());
            self::assertSame(200, $this->request('POST', '/addons/x/pages/vote', nonce: true)->get_status(), 'the route\'s own count is not the extension\'s');
        } finally {
            remove_filter('orillacart_rate_limits', $limits);
            $_SERVER['REMOTE_ADDR'] = $address;
            $this->actAs('administrator');
            $this->request('DELETE', '/addons/extensions/second', nonce: true);
        }
    }

    public function testAVisitorsReadIsAnsweredFromTheRoutesCache(): void
    {
        wp_set_current_user(0);
        $colour = 'c' . wp_generate_password(8, false);
        $first = $this->request('GET', '/addons/x/pages/listed?colour[]=' . $colour . '&colour[]=red');
        self::assertSame(200, $first->get_status(), (string) wp_json_encode($first->get_data()));
        self::assertSame('miss', $first->get_headers()['x-addon-cache'] ?? null);
        $again = $this->request('GET', '/addons/x/pages/listed?colour[]=red&colour[]=' . $colour);
        self::assertSame('hit', $again->get_headers()['x-addon-cache'] ?? null, 'the same choices in another order');
        self::assertSame($this->data($first), $this->data($again));

        $other = $this->request('GET', '/addons/x/pages/listed?colour[]=blue&colour[]=' . $colour);
        self::assertSame('miss', $other->get_headers()['x-addon-cache'] ?? null, 'other choices are another answer');

        $this->actAs('administrator');
        $signedIn = $this->request('GET', '/addons/x/pages/listed?colour[]=' . $colour . '&colour[]=red');
        self::assertArrayNotHasKey('X-Addon-Cache', $signedIn->get_headers(), 'a signed-in caller\'s answer may be theirs alone');
        self::assertSame(get_current_user_id(), $this->data($signedIn)['who'] ?? null);
    }

    private static function someAddress(): string
    {
        return '2001:db8:' . dechex(random_int(1, 0xFFFF)) . ':' . dechex(random_int(1, 0xFFFF)) . '::7';
    }

    public function testARouteThatKeepsFailingLeavesTheExtensionsOthersAnswering(): void
    {
        wp_set_current_user(0);
        $this->expectOutputRegex('/WARNING: The extension "pages" failed \(route GET \/broken\): Division by zero/');
        for ($i = 0; $i < 12; ++$i) {
            $broken = $this->request('GET', '/addons/x/pages/broken');
            self::assertSame(500, $broken->get_status(), 'a broken handler is a failure of the extension');
        }

        $answer = $this->request('GET', '/addons/x/pages/hello/ada');
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        self::assertSame('enabled', OnTheSite::get(PackageService::class)->package('pages')->state);
    }

    public function testAPageRendersOnItsBlockWithTheQueryAsTheRequest(): void
    {
        $_GET['from'] = 'the block';
        try {
            $html = do_blocks('<!-- wp:orillacart/extension-page {"extension":"pages","path":"/support"} /-->');
        } finally {
            unset($_GET['from']);
        }

        self::assertStringContainsString('<li>one</li><li>two</li>', $html);
        self::assertStringContainsString('<em>the block</em>', $html);
        self::assertSame('', trim(wp_strip_all_tags(do_blocks('<!-- wp:orillacart/extension-page {"extension":"pages","path":"/missing"} /-->'))), 'no such page: nothing');
    }

    public function testWhatAVisitorPutsInAPagesAddressRunsNoShortcode(): void
    {
        $ran = 0;
        add_shortcode('oc_probe', static function () use (&$ran): string {
            ++$ran;

            return '';
        });
        $post = wp_insert_post(['post_type' => 'page', 'post_title' => 'Shelf', 'post_status' => 'publish']);
        self::assertIsInt($post);
        $GLOBALS['wp_query'] = new \WP_Query(['page_id' => $post]);
        $_GET['country'] = '[oc_probe x=1]';
        try {
            foreach (['/refuses' => 'We do not deliver to [oc_probe x=1]', '/framed' => '[oc_probe x=1]'] as $path => $shown) {
                $html = do_shortcode(do_blocks('<!-- wp:orillacart/extension-page {"extension":"pages","path":"' . $path . '"} /-->'));
                self::assertStringContainsString($shown, html_entity_decode(html_entity_decode($html)), $path);
                self::assertSame(0, $ran, $path);
            }
        } finally {
            unset($_GET['country']);
            $GLOBALS['wp_query'] = new \WP_Query();
            wp_delete_post($post, true);
            remove_shortcode('oc_probe');
        }
    }

    /** The rest of the page is there, and the extension's failure is counted and told, as any other of it. */
    public function testAnAnswerTooLargeForAPageIsTheExtensionsFailureAndNoneOfThePages(): void
    {
        $this->expectOutputRegex('/The extension "pages" failed \(page \/endless\): The script would make more than its \d+ bytes of values/');
        $page = do_blocks('<!-- wp:orillacart/extension-page {"extension":"pages","path":"/endless"} /--><!-- wp:paragraph --><p>After it</p><!-- /wp:paragraph -->');
        self::assertStringContainsString('After it', $page);
        self::assertSame(['page /endless'], self::failed($this->data($this->request('GET', '/addons/extensions/pages'))));

        do_action('orillacart_cart_after_totals');
        self::assertEqualsCanonicalizing(['page /endless', 'slot cart_after_totals'], self::failed($this->data($this->request('GET', '/addons/extensions/pages'))));
    }

    /**
     * @param array<mixed> $package as the shop answers it
     *
     * @return list<mixed> the functions of it that failed
     */
    private static function failed(array $package): array
    {
        return array_column(\is_array($package['failures'] ?? null) ? $package['failures'] : [], 'what');
    }

    /** Design 60: an extension's screens in the Shop menu, before System, rendered from its template. */
    public function testAnExtensionsAdminPagesAreScreensOfTheShopMenu(): void
    {
        global $submenu;
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $GLOBALS['menu'] = [];
        $GLOBALS['submenu'] = [];
        do_action('admin_menu');

        self::assertIsArray($submenu);
        $shop = $submenu['orillacart'] ?? [];
        self::assertIsArray($shop);
        $items = array_values(array_filter($shop, static fn(mixed $item): bool => \is_array($item) && ($item[4] ?? '') !== 'orillacart-menu-hidden'));
        $titles = array_column($items, 0);
        // WordPress prints a menu's title as HTML: an extension's is text there (PLAN 884).
        self::assertSame(['Tickets', 'Broken&lt;img src=x onerror=go()&gt;', 'System'], \array_slice($titles, -3), 'after the shop\'s groups, before System');
        $slugs = array_column($items, 2);
        self::assertContains('orillacart-x-pages-tickets', $slugs);

        $_GET['state'] = 'open';
        ob_start();
        do_action('shop_page_orillacart-x-pages-tickets');
        $printed = (string) ob_get_clean();
        unset($_GET['state']);
        // The screen, from the template with the handler's data, in a frame of its own (design 83), with the files it names.
        self::assertStringStartsWith('<div class="wrap orillacart-extension-page" data-extension="pages"><h1>Tickets</h1><iframe class="orillacart-extension-frame" data-orillacart-frame data-extension="pages" data-embeds="tiles.example" data-extension-name="Pages" sandbox="allow-scripts" ', $printed);
        // Printed empty, its document beside it for the admin's side to give it with its key (PLAN 972).
        self::assertStringNotContainsString('srcdoc', $printed);
        self::assertSame(1, preg_match('#data-document="([^"]*)"#', $printed, $match));
        $document = html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5);
        self::assertMatchesRegularExpression('#<meta http-equiv="Content-Security-Policy" content="default-src &\#039;none&\#039;; script-src [^ ;]+/build/admin/extension-runtime\.js [^ ;]+/build/admin/extension-worker\.js; worker-src blob:; #', $document, 'only the shop\'s two files run in the window');
        self::assertStringContainsString('connect-src &#039;none&#039;', $document);
        // The screen and the extension's scripts are data for the shop's script, which nothing in them can end.
        self::assertSame(1, preg_match('#<body class="wp-core-ui"><script type="application/json" id="orillacart-frame">([^<]*)</script><script src="[^"]+/extension-runtime\.js\?ver=\w+"></script></body>#', $document, $match));
        $given = json_decode($match[1], true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($given);
        self::assertStringStartsWith('<p class="tickets">3 open, open, manager yes</p>', self::text($given['screen']));
        self::assertIsArray($given['scripts']);
        self::assertSame(['pages/admin.js'], array_column($given['scripts'], 'name'), 'the scripts the screen names');
        self::assertSame(1, preg_match_all('#<link rel="stylesheet" href="[^"]+/orillacart/extensions/pages/admin-[0-9a-f]{12}\.css">#', $document));
        self::assertStringNotContainsString('sandbox="allow-scripts allow-same-origin', $printed);

        ob_start();
        do_action('shop_page_orillacart-x-pages-broken');
        self::assertStringContainsString('<div class="notice notice-warning inline"><p>Not for you.</p></div>', (string) ob_get_clean());
    }

    /** What an extension's frame may open in the admin: the screens of the shop's menus, and no page that asks for a yes. */
    public function testAFrameIsToldTheScreensOfTheShopsMenusAndNoOtherPage(): void
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $GLOBALS['menu'] = [];
        $GLOBALS['submenu'] = [];
        $GLOBALS['_parent_pages'] = [];
        do_action('admin_menu');

        $screens = ShopMenuScreens::registered();

        self::assertContains('orillacart', $screens, 'the Shop menu\'s first screen');
        self::assertContains('orillacart-orders', $screens);
        self::assertContains('orillacart-settings', $screens);
        self::assertContains('orillacart-status', $screens);
        self::assertContains('orillacart-x-pages-tickets', $screens, 'an extension\'s screen');
        self::assertNotContains('orillacart-connect', $screens, 'the page that asks to connect an app');
        self::assertNotContains('orillacart-approve', $screens, 'the page where the assistant asks');
        self::assertSame([], array_values(array_filter($screens, static fn(string $slug): bool => !str_starts_with($slug, 'orillacart'))));
        // The two that ask are pages all the same: registered, in no menu.
        $pages = $GLOBALS['_parent_pages'];
        self::assertIsArray($pages);
        self::assertArrayHasKey('orillacart-connect', $pages);
        self::assertArrayHasKey('orillacart-approve', $pages);
    }

    /** PLAN 373: a view rendered over REST, for whoever writes the extension without a browser. */
    public function testAViewIsPreviewedAsTheShopWouldShowIt(): void
    {
        $page = $this->data($this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'page', 'name' => '/support', 'query' => ['from' => 'the console']], nonce: true));
        self::assertSame('<ul><li>one</li><li>two</li></ul><em>the console</em>', $page['html']);
        self::assertSame(['tickets' => ['one', 'two'], 'from' => 'the console'], $page['data']);

        $admin = $this->data($this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'admin_page', 'name' => '/tickets', 'query' => ['state' => 'open']], nonce: true));
        self::assertStringStartsWith('<p class="tickets">3 open, open, manager yes</p>', self::text($admin['html']));

        $route = $this->data($this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'route', 'name' => 'GET /page'], nonce: true));
        self::assertSame($this->hello(), $route['html'], 'a route answering HTML, rendered');
        // A route that is not GET is called as its own tool.
        $changing = $this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'route', 'name' => 'POST /echo'], nonce: true);
        self::assertSame([422, 'orillacart_extension_view_failed'], [$changing->get_status(), $this->data($changing)['code'] ?? null]);

        $slot = $this->data($this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'slot', 'name' => 'cart_after'], nonce: true));
        self::assertSame('<i>cart_after</i>', $slot['html']);

        // A picture is of the shop's site or of one the manager agreed to: another's address would carry what it holds there.
        $pictures = $this->data($this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'slot', 'name' => 'cart_before'], nonce: true))['html'];
        self::assertSame('<img src="https://tiles.example/1.png"><img><img src="/2.png">', $pictures);

        $refused = $this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'admin_page', 'name' => '/broken'], nonce: true);
        self::assertSame(422, $refused->get_status());
        self::assertStringContainsString('Not for you.', self::text($this->data($refused)['message']));
        $missing = $this->request('POST', '/addons/extensions/pages/preview', ['kind' => 'page', 'name' => '/nowhere'], nonce: true);
        self::assertSame(422, $missing->get_status());
    }

    public function testASlotTemplatePrintsInTheStorefrontsSlot(): void
    {
        ob_start();
        do_action('orillacart_product_after_details', ['id' => 1]);
        $printed = (string) ob_get_clean();

        // In a box of the shop's that paints nothing outside itself (PLAN 964), with no script or stylesheet of the
        // extension's: its code runs only in frames of its own (design 83).
        $box = '<div class="orillacart-extension" data-orillacart-extension="pages" style="contain: paint; isolation: isolate"><span class="note">Shelf A in product_after_details</span></div>';
        self::assertSame($box, $printed);

        // Design 59: its files are still served from the uploads folder under a name that carries the content's
        // hash, for its frames.
        $uploads = wp_upload_dir(null, false);
        $assets = OnTheSite::get(\OrillaCartExtensions\Packages\Application\ExtensionAssets::class);
        self::assertSame($uploads['baseurl'] . '/orillacart/extensions/pages/', substr((string) $assets->url('pages', 'note.css'), 0, \strlen($uploads['baseurl'] . '/orillacart/extensions/pages/')));
        $css = glob($uploads['basedir'] . '/orillacart/extensions/pages/note-*.css');
        self::assertIsArray($css);
        self::assertCount(1, $css, 'published once, under a hashed name');
        self::assertMatchesRegularExpression('#/note-[0-9a-f]{12}\.css$#', $css[0]);
        self::assertSame('.note { color: red }', file_get_contents($css[0]));

        ob_start();
        do_action('orillacart_product_after_details', ['id' => 2]);
        self::assertSame($box, (string) ob_get_clean(), 'each slot alike');

        $checked = $this->data($this->request('POST', '/addons/extensions/script-check', ['files' => ['templates/x.html' => '<script src="/a.js"></script>'], 'id' => 'draft'], nonce: true));
        $findings = \is_array($checked['findings']) ? $checked['findings'] : [];
        self::assertCount(1, $findings, (string) wp_json_encode($findings));
        $finding = \is_array($findings[0]) ? $findings[0] : [];
        self::assertSame(['templates/x.html', 1], [$finding['file'] ?? null, $finding['line'] ?? null]);
        self::assertStringContainsString('A script is taken out', self::text($finding['message'] ?? null));
        $this->request('DELETE', '/addons/extensions/pages', nonce: true);
        self::assertDirectoryDoesNotExist($uploads['basedir'] . '/orillacart/extensions/pages', 'uninstalled, files and all');
    }

    /** The answer of GET /page: the template, with money as the shop writes prices. */
    private function hello(): string
    {
        $settings = self::kernel()->container()->get(SettingsService::class);
        \assert($settings instanceof SettingsService);
        $money = new ShopMoneyText($settings);

        return '<p>Hello Ada ' . $money->text(Money::of('12.5')) . ' ' . $money->text(Money::of('3')) . '</p>';
    }

    /** @return list<array<string, mixed>> */
    private function rows(mixed $value): array
    {
        $rows = [];
        foreach (\is_array($value) ? $value : [] as $row) {
            $assoc = [];
            foreach (\is_array($row) ? $row : [] as $key => $item) {
                $assoc[(string) $key] = $item;
            }
            $rows[] = $assoc;
        }

        return $rows;
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}

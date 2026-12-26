<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Exchange\Application\AddOnProductWriting;
use OrillaCart\Exchange\Application\ProductRows;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\PackageTests;
use OrillaCartExtensions\Packages\Application\ProductMockups;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/**
 * An extension's tests that run on any shop: they make the customers, products and orders they need, in the
 * test's rolled-back transaction and without the permissions a live extension would ask for to do so, and leave
 * none of it behind. With them, what the trade extension's probes found: stock modes refused, a draft refused as a
 * matter of quantity, customers named in records unchecked, and the files sent to test and debug replacing the
 * saved ones.
 */
final class PortableExtensionTestsTest extends RestTestCase
{
    private const string ADDRESS = '{ first_name: "Ada", last_name: "Lovelace", street: "1 Navy Way", city: "Arlington", postcode: "22201", country: "US", state: "VA", phone: "555" }';

    private const string PROBE = <<<'OCS'
        extension "probe" { name: "Probe", needs: { customers: read, orders: read } }
        on person_erased fn() { return "nothing" }
        object "note" { fields: { customer: customer, text: text } }
        fields on customer { tier: text }

        test "makes what it needs on any shop" fn() {
          let with = shop.customers.create({ email: "probe-with@example.com", first_name: "Ada", last_name: "Lovelace", billing: ADDRESS })
          assert with.billing.city == "Arlington" and with.shipping_address.city == "Arlington", json.text(with)
          assert with.addresses_from_order == null and with.orders == 0, json.text(with)
          let without = shop.customers.create({ email: "probe-without@example.com", first_name: "Bo", last_name: "Lee" })
          assert without.billing == null and without.shipping_address == null and without.addresses_from_order == null, json.text(without)

          let p = shop.products.create({ name: "Probe guide", price: "9.00", type: "virtual", sku: "PROBE-GUIDE", stock_mode: "always_available" })
          assert p.published == false
          let fails = fn(work) {
            try { work() } catch e { return e.kind ~ ": " ~ e.message }
            return "it did not fail"
          }
          let draft = fails(fn() { shop.orders.create({ email: with.email, billing: with.billing, items: [{ product_id: p.id, quantity: 1 }] }) })
          assert draft starts with "refused" and "not published" in draft, draft
          shop.products.publish(p.id)
          let quoted = shop.orders.quote({ email: with.email, billing: with.billing, items: [{ product_id: p.id, quantity: 1 }] })
          assert quoted.needs_shipping == false and quoted.shipping_options == [] and quoted.subtotal > money("0"), json.text(quoted)

          let first = shop.orders.create({ email: with.email, customer_id: with.id, billing: with.billing, items: [{ product_id: p.id, quantity: 2 }] })
          let second = shop.orders.create({ email: without.email, customer_id: without.id, billing: ADDRESS, items: [{ product_id: p.id, quantity: 1 }] })
          assert first.customer_id == with.id and first.shipping_option == null, json.text(first)
          let again = shop.customers.find(without.id)
          assert again.addresses_from_order == second.number and again.billing.street == "1 Navy Way", json.text(again)
          assert shop.customers.find(with.id).addresses_from_order == null, "the account keeps its own"

          let found = shop.customers.search({ email: "PROBE-WITH@example.com" }).customers
          assert len(found) == 1 and found[0].id == with.id, json.text(found)
          let worded = shop.customers.search({ words: "Lovelace" })
          assert len(worded.customers) == 1 and worded.customers[0].id == with.id and worded.next == null, json.text(worded)
          let one = shop.customers.search({ words: "probe", limit: 1 })
          assert one.next == 2 and len(one.customers) == 1, json.text(one)
          let two = shop.customers.search({ words: "probe", limit: 1, page: one.next })
          assert len(two.customers) == 1 and two.customers[0].id != one.customers[0].id, json.text(two)
          assert len(shop.customers.search({ email: "nobody-here@example.com" }).customers) == 0

          objects.note.create({ customer: with.id, text: "made in the test" })
          fields.set("customer", without.id, "tier", "gold")
          assert fields.get("customer", without.id, "tier") == "gold"
        }

        test "what is not the shop's is refused" fn() {
          let fails = fn(work) {
            try { work() } catch e { return e.message }
            return "it did not fail"
          }
          let m = fails(fn() { objects.note.create({ customer: 999999, text: "x" }) })
          assert "no customer 999999" in m, m
          m = fails(fn() { fields.set("customer", 999999, "tier", "gold") })
          assert "no customer 999999" in m, m
          m = fails(fn() { shop.products.publish(OTHER) })
          assert "a product the test made" in m, m
          m = fails(fn() { shop.products.add_variation(OTHER, { options: { Colour: "Red" } }) })
          assert "a product the test made" in m, m
          m = fails(fn() { shop.products.trash(OTHER) })
          assert "a product the test made" in m, m
          m = fails(fn() { shop.products.unpublish(OTHER) })
          assert "a product the test made" in m, m
          m = fails(fn() { shop.products.change(OTHER, { price: "0" }) })
          assert "a product the test made" in m, m
          m = fails(fn() { shop.attributes.save_set({ id: 1, name: "Sizes", attributes: [] }) })
          assert "leave the id out" in m, m
          m = fails(fn() { shop.products.create({ name: "Probe sets", price: "1.00", attribute_set_ids: [1] }) })
          assert "sets the test made" in m, m
          m = fails(fn() { shop.customers.create({ email: "somebody@orillacart.com", first_name: "A", last_name: "B" }) })
          assert "a domain kept for tests" in m, m
        }

        test "a trade customer with forty orders" {
          shop: {
            'shop.customers.find(424242)': { id: 424242, email: "big@example.com", orders: 40, group_ids: [], billing: null },
            'shop.orders.quote({"items": []})': { needs_shipping: true, total: money("12.50") },
          }
        } fn() {
          assert shop.customers.find(424242).orders == 40
          let failed = "it did not fail"
          try { objects.note.create({ customer: 424242, text: "x" }) } catch e { failed = e.message }
          assert "no customer 424242" in failed, "a write stays real: " ~ failed
          assert shop.orders.quote({ items: [] }).total == money("12.50")
        }

        test "the stock modes it lists" fn() {
          let tracked = shop.products.create({ name: "Probe tracked", price: "1.00", stock_mode: "tracked" })
          let always = shop.products.create({ name: "Probe always", price: "1.00", stock_mode: "always_available" })
          let never = shop.products.create({ name: "Probe never", price: "1.00", stock_mode: "unavailable" })
          assert always.available == null, json.text(always)
          assert never.for_sale == false, json.text(never)
          let refused = false
          try { shop.products.create({ name: "Probe nonsense", price: "1.00", stock_mode: "nonsense" }) } catch e {
            assert "is not one of" in e.message, e.message
            refused = true
          }
          assert refused, "nonsense is not a stock mode"
          assert tracked.id > 0
        }
        OCS;

    private ?int $other = null;
    private ?int $buyer = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/probe', nonce: true);
        $writing = self::kernel()->container()->get(AddOnProductWriting::class);
        self::assertInstanceOf(AddOnProductWriting::class, $writing);
        $this->other = $writing->create(new ProductDraft(name: 'Not the probe\'s', price: '3.00'))->id;
    }

    protected function tearDown(): void
    {
        $this->request('DELETE', '/addons/extensions/probe', nonce: true);
        if ($this->other !== null) {
            wp_delete_post($this->other, true);
        }
        if ($this->buyer !== null) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($this->buyer);
        }
        parent::tearDown();
    }

    public function testATestMakesCustomersAProductAndOrdersAndLeavesNoneBehind(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $orders = static fn(): int => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_orders");
        $before = $orders();
        $this->install(['main.ocs' => $this->probe()]);

        $tests = $this->tests();
        self::assertCount(4, $tests);
        foreach ($tests as $test) {
            self::assertTrue($test['ok'], (string) wp_json_encode($test));
        }
        $effects = array_column($tests[0]['effects'], 'function');
        self::assertSame(['shop.customers.create', 'shop.customers.create', 'shop.products.create', 'shop.orders.create', 'shop.products.publish', 'shop.orders.create', 'shop.orders.create'], $effects, 'each thing made is listed, the refused order too');

        self::assertFalse(email_exists('probe-with@example.com'), 'the customers went with the test');
        self::assertFalse(email_exists('probe-without@example.com'));
        $lookup = self::kernel()->container()->get(ProductLookup::class);
        self::assertInstanceOf(ProductLookup::class, $lookup);
        self::assertNull($lookup->withSku('PROBE-GUIDE'), 'and the product');
        self::assertSame($before, $orders(), 'and the orders');
        self::assertSame('draft', get_post_status((int) $this->other), 'the shop\'s own product was not published');
        self::assertSame(['shop.customers.find', 'shop.orders.quote'], array_column($tests[2]['mocked'] ?? [], 'function'), 'the mocked reads are listed');
    }

    public function testTheProbePassesOnAShopWithNoProductsCustomersOrdersOrStockrooms(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $this->install(['main.ocs' => $this->probe()]);
        // The plugin's own container: WordPress's hooks the probe sets off run in it, and a transaction of a
        // container of the test's own beside it could not hold their writes.
        $container = Plugin::booted()?->container();
        self::assertNotNull($container);
        $tests = OnTheSite::get(PackageTests::class, $container);
        // The connection the tests' own transactions are begun on, so that they nest in this one.
        $store = $container->get(\OrillaCart\Records\Application\ObjectStore::class);
        $entities = \is_object($store) ? new \ReflectionProperty($store, 'entityManager')->getValue($store) : null;
        self::assertInstanceOf(EntityManagerInterface::class, $entities);
        $connection = $entities->getConnection();
        $p = $wpdb->prefix;
        $customers = "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = '{$p}capabilities' AND meta_value LIKE '%orillacart_customer%'";
        $records = static fn(): int => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}orillacart_orders") + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}orillacart_products") + (int) $wpdb->get_var($customers);
        // An empty shop for the length of the test, in a transaction its own tests' transactions nest in.
        $connection->beginTransaction();
        try {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            foreach (['orillacart_orders', 'orillacart_products', 'orillacart_stockrooms', 'orillacart_stock_levels'] as $table) {
                $connection->executeStatement("DELETE FROM {$p}{$table}");
            }
            $connection->executeStatement("DELETE FROM {$wpdb->posts} WHERE post_type = 'orillacart_product'");
            $connection->executeStatement("DELETE u, m FROM {$wpdb->users} u JOIN {$wpdb->usermeta} m ON m.user_id = u.ID WHERE u.ID IN (SELECT user_id FROM (SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '{$p}capabilities' AND meta_value LIKE '%orillacart_customer%') c)");
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            wp_cache_flush();
            self::assertSame(0, $records(), 'no orders, products or customers');

            $results = $tests->run('probe');
            $made = $results[0];
            self::assertTrue($made['ok'], (string) wp_json_encode($made));
            self::assertSame(0, $records(), 'and it left the shop empty');
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            $connection->rollBack();
            wp_cache_flush();
        }
    }

    public function testFilesSentToTestAndDebugLieOverTheSavedOnes(): void
    {
        $this->install(['main.ocs' => $this->probe(), 'more.ocs' => "test \"saved too\" fn() { assert true }\n"]);

        // One file more: the manifest and its needs are still the saved main.ocs's.
        $tests = $this->tests(['extra.ocs' => "test \"sent\" fn() { assert len(shop.customers.search({ limit: 1 }).customers) <= 1 }\n"]);
        self::assertSame(['makes what it needs on any shop', 'what is not the shop\'s is refused', 'a trade customer with forty orders', 'the stock modes it lists', 'saved too', 'sent'], array_column($tests, 'name'));
        self::assertSame([true, true, true, true, true, true], array_column($tests, 'ok'), (string) wp_json_encode($tests));

        // Null removes a saved file; a path sent replaces its file.
        $tests = $this->tests(['more.ocs' => null, 'main.ocs' => "extension \"probe\" { name: \"Probe\" }\non person_erased fn() { return \"nothing\" }\ntest \"replaced\" fn() { assert true }\n"]);
        self::assertSame(['replaced'], array_column($tests, 'name'));

        $debugged = $this->request('POST', '/addons/extensions/probe/debug', ['test' => 'sent', 'files' => ['extra.ocs' => "test \"sent\" fn() { assert true }\n"]], nonce: true);
        self::assertSame(200, $debugged->get_status(), (string) wp_json_encode($debugged->get_data()));
        self::assertStringNotContainsString('does not compile', (string) wp_json_encode($debugged->get_data()));
    }

    /**
     * A test finds none of what the shop has, though a manager granted the extension all of it (design 93): not its
     * customers, orders, products and carts, nor the records and fields the extension keeps while it runs.
     */
    public function testATestReachesNothingOfTheShops(): void
    {
        $customer = wp_insert_user(['user_login' => 'real-buyer', 'user_email' => 'real-buyer@example.com', 'user_pass' => wp_generate_password(), 'role' => 'orillacart_customer']);
        self::assertIsInt($customer);
        $this->buyer = $customer;
        wp_publish_post((int) $this->other);
        $script = strtr(<<<'OCS'
            extension "probe" { name: "Probe", needs: { customers: read, orders: read, products: [read, write], cart: change } }
            on person_erased fn() { return "nothing" }
            object "note" { fields: { text: text, product: product } }
            fields on product { tag: text }
            route POST "/keep" { who: manager } fn(request) {
              objects.note.create({ text: "real", product: OTHER })
              fields.set("product", OTHER, "tag", "real")
              return { found: shop.products.find(OTHER) != null, customer: shop.customers.find(BUYER) != null, notes: objects.note.count({}) }
            }
            test "reaches nothing" fn() {
              assert shop.products.find(OTHER) == null
              assert shop.products.search({ words: "probe" }).products == []
              assert shop.customers.find(BUYER) == null
              assert shop.customers.search({ email: "real-buyer@example.com" }).customers == []
              assert shop.orders.search({}).orders == []
              assert shop.products.mark(OTHER, "late") == false
              assert objects.note.count({}) == 0 and fields.get("product", OTHER, "tag") == null
              let fails = fn(work) {
                try { work() } catch e { return e.message }
                return "it did not fail"
              }
              let m = fails(fn() { objects.note.create({ text: "x", product: OTHER }) })
              assert "a test names what it made itself" in m, m
              m = fails(fn() { fields.set("product", OTHER, "tag", "x") })
              assert "a test names what it made itself" in m, m
              let gone = fails(fn() { shop.cart.add({ product_id: 1999999999, quantity: 1 }) })
              m = fails(fn() { shop.cart.add({ product_id: OTHER, quantity: 1 }) })
              assert m == gone and m != "it did not fail", m
              let made = shop.products.create({ name: "Made", price: "1.00", type: "virtual", stock_mode: "always_available" })
              shop.products.publish(made.id)
              gone = fails(fn() { shop.orders.quote({ customer_id: 1999999999, email: "a@example.com", items: [{ product_id: made.id, quantity: 1 }] }) })
              m = fails(fn() { shop.orders.quote({ customer_id: BUYER, email: "a@example.com", items: [{ product_id: made.id, quantity: 1 }] }) })
              assert m == gone and m != "it did not fail", m
              m = fails(fn() { shop.cart.add({ product_id: MOCKUP, quantity: 1 }) })
              assert "only shown" in m, m
            }
            test "finds the product mockups" fn() {
              let listed = shop.catalog.list({ per_page: 20, sort: "price_desc" })
              assert listed.total == 8 and len(listed.products) == 8, json.text(listed)
              let sold_out = 0
              let unpriced = 0
              for p in listed.products {
                if not p.in_stock { sold_out = sold_out + 1 }
                if p.price == null { unpriced = unpriced + 1 }
              }
              assert sold_out == 2 and unpriced == 1, json.text(listed)
              let one = shop.products.find(listed.products[0].id)
              assert one.name == listed.products[0].name, json.text(one)
            }
            product_filter "late" { label: "Late" fn find(text) { return null } }
            OCS, ['OTHER' => (string) $this->other, 'BUYER' => (string) $customer, 'MOCKUP' => (string) ProductMockups::FIRST]);
        $this->install(['main.ocs' => $script], ['customers:read', 'orders:read', 'products:read', 'products:write', 'cart:change']);
        self::readScriptedRoutes();
        $kept = $this->request('POST', '/addons/x/probe/keep', [], nonce: true);
        self::assertSame(['found' => true, 'customer' => true, 'notes' => 1], (array) $kept->get_data(), 'the extension itself finds them');

        $said = $this->tests();
        self::assertSame([true, true], array_column($said, 'ok'), (string) wp_json_encode($said));
    }

    /** A situation written once as JSON, with its requests checked, and used by the tests that name it (PLAN 1397). */
    public function testATestRunsInTheSituationOfItsExample(): void
    {
        $script = <<<'OCS'
            extension "probe" { name: "Probe", needs: { http: ["api.carrier.example"], orders: read } }
            on person_erased fn() { return "nothing" }
            settings { api_key: secret { label: "Key" }, count: number { label: "Count" } }
            fn parcels(number) {
              let order = shop.orders.find(number)
              return http.get("https://api.carrier.example/parcels", { query: { order: order.number }, headers: { "X-Key": settings.get("api_key") } }).json.parcels
            }
            test "lists them" { example: "two-parcels" } fn() {
              assert len(parcels(1007)) == 2 and shop.orders.find(1).total == money("9.00")
              assert time.today() == "2026-12-25" and settings.get("count") == "3", settings.get("count")
            }
            test "writes over it" { example: "two-parcels", settings: { api_key: "another" } } fn() { parcels(1007) }
            test "names none" { example: "three-parcels" } fn() { assert true }
            OCS;
        $example = '{ "title": "Two parcels", "now": "2026-12-25 10:00", "settings": { "api_key": "made-up", "count": 3 },
            "shop": { "shop.orders.find": { "number": 1007, "total": { "$money": "9.00" } } },
            "http": [{ "request": { "method": "GET", "url": "https://api.carrier.example/parcels", "query": { "order": "1007" }, "headers": { "X-Key": "made-up" } }, "response": { "json": { "parcels": [{ "code": "A1" }, { "code": "B2" }] } } }] }';
        $this->install(['main.ocs' => $script, 'examples/two-parcels.json' => $example], ['http', 'orders:read']);

        $said = $this->tests();
        self::assertSame([true, false, false], array_column($said, 'ok'), (string) wp_json_encode($said));
        self::assertStringContainsString('but the header "x-key" is "another" and not "made-up"', (string) $said[1]['message']);
        self::assertSame(['GET https://api.carrier.example/parcels'], $said[1]['unused'], 'reported, and not what failed it');
        self::assertStringContainsString('There is no example "three-parcels": the extension has two-parcels.', (string) $said[2]['message']);

        $refused = $this->request('PUT', '/addons/extensions/probe/files/examples/two-parcels.json', ['content' => '{ "title": "x", "https": [] }'], nonce: true);
        self::assertSame(422, $refused->get_status(), (string) wp_json_encode($refused->get_data()));
        self::assertStringContainsString('examples/two-parcels.json: The file has no field \"https\"', (string) wp_json_encode($refused->get_data(), JSON_UNESCAPED_SLASHES));
    }

    /** What an extension shows is drawn in its tests as the shop draws it, by hand and for each example (PLAN 1398). */
    public function testATestDrawsAViewAndEveryViewAnExampleShows(): void
    {
        $script = <<<'OCS'
            extension "probe" { name: "Probe", needs: { http: ["api.carrier.example"], embed: ["pictures.example"], orders: read, customers: read } }
            on person_erased fn() { return "nothing" }
            site_block "tracking" { title: "Tracking", template: "tracking.html", settings: { count: number { label: "Count" } }, fn render(settings, context) {
              return { parcels: http.get("https://api.carrier.example/parcels").json.parcels|slice(0, settings.count ?? 1) }
            } }
            site_block "plain" { title: "Plain", inner: true, fn render(settings, context) { return "<p onclick='x()'>in " ~ context.content ~ "</p>" } }
            product_block "badge" { title: "Badge", fn render(product, settings) { return "<b>" ~ product.name ~ " " ~ product.price ~ "</b>" } }
            page "/about" { template: "about.html" } fn(request) { return { who: request.query.who } }
            slot "product_after_form" { template: "about.html" } fn(context) { return { who: context.arguments[0] } }
            route GET "/count" fn(request) { return { count: 3 } }
            email_part "note" { title: "Note", about: ["order"], fn pieces(email) { return [email.order == 7 ? { type: "text", text: "Your note" } : { type: "wrong" }] } }
            test "draws a block" { example: "two" } fn() {
              let shown = views.show("site_block", "tracking", { settings: { count: 2 } })
              assert "A1" in shown.html and "B2" in shown.html and shown.data.parcels[1].code == "B2", shown.html
              assert "https://pictures.example/a.png" in shown.html, shown.html
              assert views.show("site_block", "plain").html == "<p>in (blocks)</p>"
            }
            test "draws the others" fn() {
              assert views.show("product_block", "badge").html starts with "<b>Desk lamp"
              let sold_out = shop.catalog.list({ words: "mug" }).products[0]
              assert views.show("product_block", "badge", { product: sold_out.id }).html starts with "<b>Ceramic mug"
              assert views.show("page", "/about", { query: { who: "Ann" } }).html == "<p>Ann</p>"
              assert views.show("slot", "product_after_form", { arguments: ["Bob"] }).html == "<p>Bob</p>"
              assert views.show("route", "GET /count").data.count == 3
              assert "Your note" in views.show("email_part", "note", { arguments: [{ order: 7 }] }).html
            }
            test "a piece that breaks a rule" fn() { views.show("email_part", "note", { arguments: [{ order: 8 }] }) }
            test "none so called" fn() { views.show("page", "/other") }
            OCS;
        $http = '"http": [{ "request": { "method": "GET", "url": "https://api.carrier.example/parcels" }, "response": { "json": { "parcels": [{ "code": "A1" }, { "code": "B2" }] } } }]';
        $this->install([
            'main.ocs' => $script,
            'templates/tracking.html' => '<ul>{{#parcels}}<li>{{ code }}</li>{{/parcels}}</ul><img src="https://pictures.example/a.png" alt="">',
            'templates/about.html' => '<p>{{ who }}</p>',
            'examples/two.json' => '{ "title": "Two parcels", ' . $http . ', "shows": [{ "kind": "site_block", "name": "tracking", "settings": { "count": 2 } }] }',
            'examples/none.json' => '{ "title": "The carrier is not asked", "shows": [{ "kind": "site_block", "name": "tracking" }, { "kind": "site_block", "name": "tracking", "settings": { "size": 2 } }] }',
        ], ['http', 'embed:pictures.example', 'orders:read', 'customers:read']);

        $said = $this->tests();
        self::assertSame(['draws a block', 'draws the others', 'a piece that breaks a rule', 'none so called', 'none: site_block tracking', 'none: site_block tracking', 'two: site_block tracking'], array_column($said, 'name'), (string) wp_json_encode($said));
        self::assertSame([true, true, false, false, false, false, true], array_column($said, 'ok'), (string) wp_json_encode($said));
        self::assertStringContainsString('The extension declares no page "/other": it has /about.', (string) $said[3]['message']);
        self::assertStringContainsString('https://api.carrier.example/parcels', (string) $said[4]['message']);
        self::assertSame('The block "tracking" has no setting "size": it has count.', $said[5]['message']);
    }

    /** The guide's worked example, its files as they are written there: what an extension's writer copies works. */
    public function testTheGuidesCarouselPassesItsTestsAndIsDrawn(): void
    {
        $guide = (string) file_get_contents(\dirname(__DIR__, 2) . '/docs/extension-scripts-guide.md');
        $files = [];
        preg_match_all('/^`([\w.\/-]+)`:\n\n```\w*\n(.*?)^```$/ms', substr($guide, (int) strpos($guide, '## 18. ')), $found, \PREG_SET_ORDER);
        foreach ($found as [, $path, $content]) {
            $files[$path] = $content;
        }
        self::assertSame(['main.ocs', 'templates/carousel.html', 'assets/carousel.css', 'assets/carousel.js', 'examples/new-in.json'], array_keys($files));
        $made = $this->request('POST', '/addons/extensions', ['id' => 'probe', 'name' => 'Probe', 'files' => $files], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));

        $said = $this->tests();
        self::assertSame([true, true, true], array_column($said, 'ok'), (string) wp_json_encode($said));
    }

    /** A draft's templates and filters are its own, and a changed one's are the changed ones (PLAN 1386). */
    public function testATestUsesTheTemplatesAndFiltersOfTheFilesItTests(): void
    {
        $script = <<<'OCS'
            extension "probe" { name: "Probe", needs: { products: [read, write] } }
            on person_erased fn() { return "nothing" }
            product_filter "late" { label: "Late" fn find(text) { return null } }
            test "shows and marks" fn() {
              let p = shop.products.create({ name: "Probe marked", price: "1.00" })
              assert shop.products.mark(p.id, "late") and shop.products.is_marked(p.id, "late")
              assert "SAID" in json.text(view("card.html", {}))
            }
            OCS;
        $made = $this->request('POST', '/addons/extensions', ['id' => 'probe', 'name' => 'Probe', 'files' => ['main.ocs' => str_replace('SAID', 'one', $script), 'templates/card.html' => '<p>one</p>']], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $said = $this->tests();
        self::assertSame([true], array_column($said, 'ok'), 'a draft: ' . wp_json_encode($said));

        $enabled = $this->enableExtension('probe', ['products:read', 'products:write']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
        $said = $this->tests(['main.ocs' => str_replace(['SAID', '"late"'], ['two', '"later"'], $script), 'templates/card.html' => '<p>two</p>']);
        self::assertSame([true], array_column($said, 'ok'), 'files sent over an enabled one: ' . wp_json_encode($said));
    }

    public function testAnImportRowTakesEachStockModeItLists(): void
    {
        $rows = self::kernel()->container()->get(ProductRows::class);
        self::assertInstanceOf(ProductRows::class, $rows);
        foreach (['tracked', 'always_available', 'unavailable'] as $mode) {
            [$added, , $id] = $rows->import(['name' => 'Row ' . $mode, 'price' => '2.00', 'stock_mode' => $mode]);
            try {
                self::assertTrue($added, $mode);
            } finally {
                wp_delete_post($id, true);
            }
        }
    }

    private function probe(): string
    {
        return str_replace(['ADDRESS', 'OTHER'], [self::ADDRESS, (string) $this->other], self::PROBE);
    }

    /**
     * @param array<string, string> $files
     * @param list<string>          $grant
     */
    private function install(array $files, array $grant = ['customers:read', 'orders:read']): void
    {
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'probe', 'name' => 'Probe', 'files' => $files], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        // Granted only what it declares: nothing it makes in its tests asks for more.
        $enabled = $this->enableExtension('probe', $grant);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    /**
     * @param array<string, string|null>|null $files
     *
     * @return list<array{name: string, ok: bool, message: ?string, unused: list<string>, effects: list<array{function: string}>, mocked?: list<array{function: string}>}>
     */
    private function tests(?array $files = null): array
    {
        $answer = $this->request('POST', '/addons/extensions/probe/test', $files === null ? [] : ['files' => $files], nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $tests = $this->data($answer)['tests'] ?? [];
        self::assertIsArray($tests);

        /** @var list<array{name: string, ok: bool, message: ?string, unused: list<string>, effects: list<array{function: string}>, mocked?: list<array{function: string}>}> $tests */
        return $tests;
    }
}

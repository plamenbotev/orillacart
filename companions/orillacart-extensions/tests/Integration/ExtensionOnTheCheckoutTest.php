<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Exchange\Application\AddOnProductWriting;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Tests\Integration\RestTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Design 87: an extension changes the shopper's cart as the shop's buttons do, and shows a frame on the checkout. */
final class ExtensionOnTheCheckoutTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "wraps" { name: "Wraps & co", needs: { NEEDS } }
        on person_erased nothing
        route GET "/cart" { who: public } fn(request) { return shop.cart.show() }
        route POST "/cart" { who: public } fn(request) { return shop.cart.show() }
        route POST "/add" { who: public } fn(request) { return shop.cart.add({ product_id: request.body.id, quantity: request.body.quantity }) }
        route POST "/change" { who: public } fn(request) { return shop.cart.change(request.body.line, request.body.quantity) }
        route POST "/remove" { who: public } fn(request) { return shop.cart.remove(request.body.line) }
        slot "cart_after" { template: "count.html" } fn(context) { return { items: shop.cart.show().items } }
        slot "checkout_after_details" { template: "wrap.html", assets: ["wrap.js"] }
        test "fills a cart of its own" fn() {
          let p = shop.products.create({ name: "Paper", price: "2.50", stock_mode: "always_available" })
          shop.products.publish(p.id)
          let cart = shop.cart.add({ product_id: p.id, quantity: 2 })
          assert cart.items == 2 and cart.subtotal == money("5"), json.text(cart)
          assert shop.cart.change(cart.lines[0].id, 3).items == 3
          assert shop.cart.remove(cart.lines[0].id).lines == []
          let failed = null
          try { shop.cart.add({ product_id: 999999 }) } catch e { failed = e }
          assert failed.kind == "refused", json.text(failed)
        }
        test "begins with an empty one" fn() { assert shop.cart.show().items == 0 }
        OCS;

    private int $paper = 0;

    protected function setUp(): void
    {
        parent::setUp();
        unset($_COOKIE[CartOwner::COOKIE]);
        $this->actAs('administrator');
        $writing = self::kernel()->container()->get(AddOnProductWriting::class);
        self::assertInstanceOf(AddOnProductWriting::class, $writing);
        $this->paper = $writing->create(new ProductDraft(name: 'Paper', price: '2.50', stockMode: 'always_available'))->id;
        $writing->publish($this->paper);
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[CartOwner::COOKIE]);
        $GLOBALS['wp_query'] = new \WP_Query();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/wraps', nonce: true);
        wp_delete_post($this->paper, true);
        parent::tearDown();
    }

    public function testARouteOfThePagesChangesTheShoppersCart(): void
    {
        $this->install('cart: change, checkout: show, assets: serve', ['cart:change', 'checkout:show', 'assets']);
        wp_set_current_user(0);

        $added = $this->called('add', ['id' => $this->paper, 'quantity' => 2]);
        self::assertSame(2, $added['items']);
        self::assertTrue($added['orderable']);
        $line = self::rows($added['lines'])[0];
        self::assertSame([$this->paper, 'Paper', 2], [$line['product_id'], $line['name'], $line['quantity']]);
        self::assertNotEmpty($_COOKIE[CartOwner::COOKIE] ?? '', 'the browser was given its cart');
        self::assertSame(2, $this->data($this->request('GET', '/cart'))['items'], 'the shop shows the same cart');

        self::assertSame(5, $this->called('change', ['line' => $line['id'], 'quantity' => 5])['items']);
        self::assertSame(5, $this->called('cart')['items']);
        self::assertSame([], $this->called('remove', ['line' => $line['id']])['lines']);

        $refused = $this->request('POST', '/addons/x/wraps/add', ['id' => 999999, 'quantity' => 1], nonce: true);
        self::assertGreaterThanOrEqual(400, $refused->get_status());
        self::assertLessThan(500, $refused->get_status(), 'a refusal with the shop\'s words, no breakage');
    }

    /** PLAN 1521. */
    public function testASlotOfTheCartSaysWhatIsInIt(): void
    {
        $this->install('cart: change, checkout: show, assets: serve', ['cart:change', 'checkout:show', 'assets']);
        wp_set_current_user(0);
        $this->called('add', ['id' => $this->paper, 'quantity' => 3]);

        self::assertStringContainsString('<p>3 in the cart</p>', do_blocks('<!-- wp:orillacart/cart /-->'));
    }

    public function testWithoutAShoppersPageThereIsNoCart(): void
    {
        $this->install('cart: change, checkout: show, assets: serve', ['cart:change', 'checkout:show', 'assets']);
        wp_set_current_user(0);

        $this->expectOutputRegex('/there is no shopper here/');
        self::assertSame(500, $this->request('GET', '/addons/x/wraps/cart', nonce: true)->get_status(), 'the answer to a GET may be kept for everyone');
        self::assertArrayNotHasKey(CartOwner::COOKIE, $_COOKIE);
    }

    public function testAnExtensionTriesItOnACartOfTheTests(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $carts = static fn(): int => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_carts");
        $before = $carts();
        $this->install('cart: change, checkout: show, assets: serve', ['cart:change', 'checkout:show', 'assets']);

        $answer = $this->data($this->request('POST', '/addons/extensions/wraps/test', nonce: true));
        foreach (self::rows($answer['tests']) as $test) {
            self::assertTrue($test['ok'], (string) wp_json_encode($test));
        }
        self::assertSame($before, $carts());
        self::assertArrayNotHasKey(CartOwner::COOKIE, $_COOKIE);
    }

    /** @param list<string> $grant */
    #[DataProvider('grants')]
    public function testAFrameShowsOnTheCheckoutOnlyWhereTheManagerLetIt(string $needs, array $grant, bool $shows, bool $fills): void
    {
        $this->install($needs, $grant, 'extension "wraps" { name: "Wraps & co", needs: { NEEDS } }' . "\non person_erased nothing\n" . 'page "/wrap" { template: "wrap.html", assets: ["wrap.js"] } fn(request) { return {} }');
        $page = $this->page('<!-- wp:orillacart/checkout /-->');
        $GLOBALS['wp_query'] = new \WP_Query(['page_id' => $page]);
        do_action('wp');

        $html = self::frame();
        self::assertSame($shows, str_contains($html, '<iframe'), $html);
        if ($shows) {
            self::assertMatchesRegularExpression('/<div data-orillacart-stays="[0-9a-f]{16}">/', $html);
            self::assertStringContainsString('data-place="checkout"', $html);
            self::assertStringContainsString('data-embeds=""', $html);
            self::assertStringNotContainsString('data-embed-forms', $html);
            self::assertStringNotContainsString('maps.example', $html);
            self::assertSame(!$fills, str_contains($html, 'data-cart="closed"'));
            self::assertSame($html, self::frame(), 'the same, so it stays where the page is drawn anew');
        }
        wp_delete_post($page, true);

        $elsewhere = $this->page('Hello.');
        $GLOBALS['wp_query'] = new \WP_Query(['page_id' => $elsewhere]);
        $html = self::frame();
        self::assertStringContainsString('<iframe', $html);
        self::assertStringContainsString('data-embeds="maps.example"', $html);
        self::assertSame(\in_array('embed_forms:maps.example', $grant, true), str_contains($html, 'data-embed-forms="maps.example"'));
        self::assertStringNotContainsString('data-cart', $html, 'there the shopper\'s click is enough');
        wp_delete_post($elsewhere, true);
    }

    /** @return iterable<string, array{string, list<string>, bool, bool}> */
    public static function grants(): iterable
    {
        yield 'not granted' => ['assets: serve, embed: ["maps.example"], cart: change', ['assets', 'embed:maps.example', 'cart:change'], false, false];
        yield 'granted' => ['assets: serve, embed: ["maps.example"], checkout: show', ['assets', 'embed:maps.example', 'checkout:show'], true, false];
        yield 'granted with forms of the site shown' => ['assets: serve, embed: ["maps.example"], embed_forms: ["maps.example"], checkout: show', ['assets', 'embed:maps.example', 'embed_forms:maps.example', 'checkout:show'], true, false];
        yield 'granted with the cart' => ['assets: serve, embed: ["maps.example"], checkout: show, cart: change', ['assets', 'embed:maps.example', 'checkout:show', 'cart:change'], true, true];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function called(string $route, array $body = []): array
    {
        $answer = $this->request('POST', "/addons/x/wraps/{$route}", $body, nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));

        return self::map($this->data($answer));
    }

    private static function frame(): string
    {
        return do_blocks('<!-- wp:orillacart/extension-page {"extension":"wraps","path":"/wrap"} /-->');
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $rows): array
    {
        self::assertIsArray($rows);

        return array_values(array_map(self::map(...), $rows));
    }

    /** @return array<string, mixed> */
    private static function map(mixed $value): array
    {
        self::assertIsArray($value);
        $map = [];
        foreach ($value as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }

    private function page(string $content): int
    {
        $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E', 'post_content' => $content]);
        self::assertIsInt($id);

        return $id;
    }

    /** @param list<string> $grant */
    private function install(string $needs, array $grant, string $script = self::SCRIPT): void
    {
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'wraps', 'name' => 'Wraps & co', 'files' => [
            'main.ocs' => str_replace('NEEDS', $needs, $script) . "\n",
            'templates/wrap.html' => '<p>Wrap it?</p>',
            'templates/count.html' => '<p>{{ items }} in the cart</p>',
            'assets/wrap.js' => 'console.log(1)',
        ]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        $enabled = $this->enableExtension('wraps', $grant);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
        self::readScriptedRoutes();
    }
}

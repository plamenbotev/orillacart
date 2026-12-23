<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\AgentErrors;
use OrillaCart\Agents\Application\Dto\UcpRequest;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Agents\Application\UcpService;
use OrillaCart\Agents\Infrastructure\WordPress\DatabaseIdempotentAnswers;
use OrillaCart\Agents\Infrastructure\WordPress\Hooks\AgentHandover;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentCommerceSwitch;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentErrors;
use OrillaCart\Agents\Infrastructure\WordPress\OptionSigningKeyStore;
use OrillaCart\Agents\Infrastructure\WordPress\WordPressAgentEndpoints;
use OrillaCart\Cart\Application\CartAdding;
use OrillaCart\Cart\Application\CartChanges;
use OrillaCart\Cart\Application\CartJoins;
use OrillaCart\Cart\Application\CartPlacing;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartLineView;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use OrillaCart\Shared\I18n\AskedLanguage;
use OrillaCart\Storefront\Application\ShopPagesService;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\ShopperCurrency;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\Shopper;
use OrillaCart\Tests\Fixtures\Agents\SigningAgent;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;

/**
 * Design 75: a shopper's agent buys through UCP. It reads the shop's profile, finds a product as shoppers find it,
 * makes a checkout session of one of the shop's carts, sets the buyer, and is handed a link for the buyer to pay at
 * the shop's checkout; the order placed from the cart completes the session. Retries with the same key get the same
 * answer; the agent's profile decides the capabilities; nothing answers while the owner has not switched it on.
 */
final class ShoppersAgentsTest extends RestTestCase
{
    private const string AGENT = 'https://agent.example/profile.json';
    private const string OLD_AGENT = 'https://old-agent.example/profile.json';

    /** @var list<int> */
    private array $posts = [];
    private int $product;
    /** @var (\Closure(mixed, array<mixed>, string): mixed)|null */
    private ?\Closure $profiles = null;
    private mixed $wasOn = null;
    /** @var list<array<string, string>> the public keys the agent's profile publishes */
    private array $keys = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->wasOn = get_option(OptionAgentCommerceSwitch::OPTION);
        update_option(OptionAgentCommerceSwitch::OPTION, '1');
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Agent guide ' . uniqid(), 'post_status' => 'publish']);
        self::assertIsInt($post);
        $this->posts[] = $post;
        $this->product = $post;
        self::assertSame(200, $this->request('PUT', "/products/{$post}", ['price' => '12.5', 'type' => 'virtual', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work(['search'], 100, 'test')->count() > 0);
        $this->keys = [];
        $this->profiles = function (mixed $pre, array $args, string $url): mixed {
            $version = match ($url) {
                self::AGENT => Ucp::VERSION,
                self::OLD_AGENT => '2026-01-11',
                default => null,
            };
            if ($version === null) {
                return $pre;
            }
            $capabilities = [];
            foreach (array_keys(Ucp::CAPABILITIES) as $name) {
                $capabilities[$name] = [['version' => $version]];
            }

            return ['headers' => [], 'body' => (string) wp_json_encode(['ucp' => ['version' => $version, 'capabilities' => $capabilities], 'keys' => $this->keys]), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        };
        add_filter('pre_http_request', $this->profiles, 10, 3);
        delete_transient('orillacart_ucp_agent_' . md5(self::AGENT));
        delete_transient('orillacart_ucp_agent_' . md5(self::OLD_AGENT));
        wp_set_current_user(0);
    }

    /** What the buyer's link names a session by, which the agent is never told apart from the link. */
    private function handoverOf(string $id): string
    {
        return (string) $this->db()->get_var((string) $this->db()->prepare('SELECT handover_id FROM %i WHERE id = %s', $this->db()->prefix . 'orillacart_agent_checkouts', $id));
    }

    /** An order of the product the agents put in their sessions; a test one, so whatever a failed test leaves goes with the test data. */
    private function ordered(): int
    {
        $was = get_current_user_id();
        $this->actAs('administrator');
        $placed = $this->request('POST', '/orders', ['email' => 'shopper@example.com', 'billing' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Main St', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'], 'items' => [['product_id' => $this->product, 'quantity' => 2]], 'paid' => false, 'test' => true], nonce: true);
        wp_set_current_user($was);
        self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
        $number = $this->data($placed)['number'] ?? null;
        self::assertIsInt($number);

        return $number;
    }

    private function db(): \wpdb
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb;
    }

    protected function tearDown(): void
    {
        if (\is_callable($this->profiles)) {
            remove_filter('pre_http_request', $this->profiles, 10);
        }
        $this->wasOn === false ? delete_option(OptionAgentCommerceSwitch::OPTION) : update_option(OptionAgentCommerceSwitch::OPTION, $this->wasOn);
        delete_option(OptionSigningKeyStore::OPTION);
        delete_option(OptionAgentErrors::OPTION);
        $this->db()->query("DELETE FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform LIKE '%agent.example'");
        $this->db()->query("DELETE FROM {$this->db()->options} WHERE option_name LIKE '\\_orillacart\\_ucp\\_sig\\_%'");
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        parent::tearDown();
    }

    /**
     * PLAN 676: UCP's cart capability. A cart gathers items before anyone is asked to buy; the checkout made
     * from it is the same session, so the two show the same lines whichever is changed.
     */
    public function testAnAgentGathersACartAndMakesTheCheckoutOfIt(): void
    {
        self::assertArrayHasKey(Ucp::CART, self::list(self::at(json_decode((string) wp_json_encode($this->ucp()->profile()), true), 'ucp', 'capabilities')));
        self::assertNull(UcpSchemas::wrong('ucp.json#/$defs/business_schema', (string) wp_json_encode($this->ucp()->profile()['ucp'])), 'PLAN 675: the profile is what UCP\'s schema says a business publishes');
        $line = fn(int $quantity): array => ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => $quantity]]];
        self::assertSame(400, $this->ucpRequest('POST', '/ucp/carts', $line(1))->get_status(), 'a change carries an Idempotency-Key');

        $made = $this->ucpRequest('POST', '/ucp/carts', $line(1), 'key-' . uniqid());
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $cart = $this->body($made);
        $id = $cart['id'] ?? null;
        self::assertIsString($id);
        self::assertMatchesRegularExpression('/^cart_[a-f0-9]{32}$/', $id);
        self::assertSame(['ucp', 'id', 'currency', 'line_items', 'totals', 'messages', 'links', 'expires_at'], array_keys($cart), 'a cart has no status, no buyer and no link to pay at');
        self::assertSame([Ucp::CART], array_keys(self::list(self::at($cart, 'ucp', 'capabilities'))));
        self::assertSame([1, 1250, []], [self::at($cart, 'line_items', 0, 'quantity'), array_column(self::list($cart['totals']), 'amount', 'type')['total'] ?? null, $cart['messages']], 'an estimate, and nothing a cart lacks');
        // A cart is no checkout until one is asked for.
        self::assertSame(404, $this->ucpRequest('GET', '/ucp/checkout-sessions/chk_' . substr($id, 5))->get_status());
        self::assertSame('0', $this->db()->get_var("SELECT COALESCE(SUM(started), 0) FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'"), 'no checkout started yet');

        // The whole cart again.
        $changed = $this->body($this->ucpRequest('PUT', '/ucp/carts/' . $id, $line(3), 'key-' . uniqid()));
        self::assertSame([3, 3750], [self::at($changed, 'line_items', 0, 'quantity'), array_column(self::list($changed['totals'] ?? null), 'amount', 'type')['total'] ?? null]);
        self::assertSame($changed, $this->body($this->ucpRequest('GET', '/ucp/carts/' . $id)));

        // The checkout of it: the cart's lines, whatever lines the request names; the buyer, which a cart has not, from the request.
        $from = ['cart_id' => $id, 'line_items' => $line(9)['line_items'], 'buyer' => ['email' => 'shopper@example.com']];
        $asked = $this->ucpRequest('POST', '/ucp/checkout-sessions', $from, 'key-' . uniqid());
        self::assertSame(201, $asked->get_status(), (string) wp_json_encode($asked->get_data()));
        $checkout = $this->body($asked);
        self::assertSame(['chk_' . substr($id, 5), 3, 'shopper@example.com'], [$checkout['id'] ?? null, self::at($checkout, 'line_items', 0, 'quantity'), self::at($checkout, 'buyer', 'email')]);
        self::assertIsString($checkout['continue_url'] ?? null);
        $checkoutId = $checkout['id'];
        self::assertIsString($checkoutId);
        self::assertSame('1', $this->db()->get_var("SELECT SUM(started) FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'"));
        // Asked again, with another key and another buyer: the checkout there is, as it is.
        $again = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['cart_id' => $id, 'buyer' => ['email' => 'other@example.com']], 'key-' . uniqid()));
        self::assertSame([$checkout['id'], 'shopper@example.com'], [$again['id'] ?? null, self::at($again, 'buyer', 'email')]);
        self::assertSame('1', $this->db()->get_var("SELECT SUM(started) FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'"));
        self::assertSame('1', $this->db()->get_var((string) $this->db()->prepare('SELECT COUNT(*) FROM %i WHERE id = %s', $this->db()->prefix . 'orillacart_agent_checkouts', $checkoutId)));

        // The two stay one: the cart changed is the checkout changed.
        $this->ucpRequest('PUT', '/ucp/carts/' . $id, $line(2), 'key-' . uniqid());
        self::assertSame(2, self::at($this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $checkoutId)), 'line_items', 0, 'quantity'));
        $this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $checkoutId, $line(4) + ['buyer' => ['email' => 'shopper@example.com']], 'key-' . uniqid());
        self::assertSame(4, self::at($this->body($this->ucpRequest('GET', '/ucp/carts/' . $id)), 'line_items', 0, 'quantity'));

        // Cancelled, it answers as it was, and is not there afterwards: said as an outcome, not as a missing page.
        $cancelled = $this->ucpRequest('POST', '/ucp/carts/' . $id . '/cancel', [], 'key-' . uniqid());
        self::assertSame([200, $id, 4], [$cancelled->get_status(), $this->body($cancelled)['id'] ?? null, self::at($this->body($cancelled), 'line_items', 0, 'quantity')]);
        $gone = $this->ucpRequest('GET', '/ucp/carts/' . $id);
        self::assertSame([200, 'error', 'not_found'], [$gone->get_status(), self::at($this->body($gone), 'ucp', 'status'), self::at($this->body($gone), 'messages', 0, 'code')]);
        self::assertSame('not_found', self::at($this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['cart_id' => $id], 'key-' . uniqid())), 'messages', 0, 'code'));
        self::assertSame('canceled', $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $checkoutId))['status'] ?? null, 'the checkout made from it ended with it');
        self::assertSame('not_found', self::at($this->body($this->ucpRequest('GET', '/ucp/carts/cart_' . str_repeat('0', 32))), 'messages', 0, 'code'));

        // The same over MCP: the cart under `cart`.
        $tool = fn(string $name, array $arguments): array => $this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => ['meta' => ['ucp-agent' => ['profile' => self::AGENT]]] + $arguments]]);
        $viaMcp = self::at($tool('create_cart', ['cart' => $line(2)]), 'result', 'structuredContent');
        self::assertSame(2, self::at($viaMcp, 'line_items', 0, 'quantity'), (string) wp_json_encode($viaMcp));
        $mcpId = self::at($viaMcp, 'id');
        self::assertIsString($mcpId);
        self::assertSame(5, self::at($tool('update_cart', ['id' => $mcpId, 'cart' => $line(5)]), 'result', 'structuredContent', 'line_items', 0, 'quantity'));
        self::assertSame(5, self::at($tool('get_cart', ['id' => $mcpId]), 'result', 'structuredContent', 'line_items', 0, 'quantity'));
        self::assertArrayHasKey('error', $tool('cancel_cart', ['id' => $mcpId]), 'cancelling carries an idempotency key');
        $ended = $this->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'cancel_cart', 'arguments' => ['meta' => ['ucp-agent' => ['profile' => self::AGENT], 'idempotency-key' => 'key-' . uniqid()], 'id' => $mcpId]]]);
        self::assertSame($mcpId, self::at($ended, 'result', 'structuredContent', 'id'));
    }

    public function testAnAgentFindsAProductAndHandsTheBuyerACheckoutOfIt(): void
    {
        $profile = json_decode((string) wp_json_encode($this->ucp()->profile()), true);
        self::assertIsArray($profile);
        self::assertSame(Ucp::VERSION, self::at($profile, 'ucp', 'version'));
        self::assertSame(['rest', 'mcp'], array_column(self::list(self::at($profile, 'ucp', 'services', Ucp::SERVICE)), 'transport'));
        self::assertArrayHasKey(Ucp::CHECKOUT, self::list(self::at($profile, 'ucp', 'capabilities')));
        // PLAN 672: the shop's public signing key, beside the ucp member; the private half is kept sealed.
        $published = self::list($profile['keys'] ?? null);
        self::assertCount(1, $published);
        self::assertIsArray($published[0]);
        self::assertSame(['EC', 'P-256', 'sig', 'ES256'], [$published[0]['kty'] ?? null, $published[0]['crv'] ?? null, $published[0]['use'] ?? null, $published[0]['alg'] ?? null]);
        self::assertSame(['kid', 'kty', 'crv', 'x', 'y', 'use', 'alg'], array_keys($published[0]), 'nothing of the private key');
        self::assertSame($published, self::list($this->ucp()->profile()['keys'] ?? null), 'the same key each time');
        $kept = (string) wp_json_encode(get_option(OptionSigningKeyStore::OPTION));
        self::assertStringContainsString('orillacart:sealed:', $kept);
        self::assertStringNotContainsString('PRIVATE KEY', $kept);

        $found = $this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'Agent guide', 'pagination' => ['limit' => 5]]);
        self::assertSame(200, $found->get_status(), (string) wp_json_encode($found->get_data()));
        $products = $this->body($found)['products'] ?? null;
        self::assertIsArray($products);
        $product = array_values(array_filter($products, fn(mixed $p): bool => \is_array($p) && ($p['id'] ?? null) === 'prod_' . $this->product))[0] ?? null;
        self::assertIsArray($product, 'the shop\'s own search finds it');
        self::assertSame(1250, self::at($product, 'price_range', 'min', 'amount'), 'in minor units');
        $variant = self::at($product, 'variants', 0);
        self::assertIsArray($variant);
        self::assertSame('prod_' . $this->product, $variant['id'] ?? null, 'a simple product is its own variant');

        $create = ['line_items' => [['item' => ['id' => $variant['id']], 'quantity' => 2]]];
        $made = $this->ucpRequest('POST', '/ucp/checkout-sessions', $create, 'key-' . uniqid());
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $session = $this->body($made);
        self::assertSame('incomplete', $session['status'] ?? null);
        self::assertSame(['version' => Ucp::VERSION, 'status' => 'success'], array_intersect_key(\is_array($session['ucp'] ?? null) ? $session['ucp'] : [], ['version' => 1, 'status' => 1]));
        self::assertContains('$.buyer.email', array_column(\is_array($session['messages'] ?? null) ? $session['messages'] : [], 'path'));
        $id = $session['id'] ?? null;
        self::assertIsString($id);
        $lines = $session['line_items'] ?? null;
        self::assertIsArray($lines);
        self::assertSame(2, self::at($lines, 0, 'quantity'));
        $total = self::at(array_values(array_filter(self::list($session['totals'] ?? null), static fn(mixed $t): bool => \is_array($t) && ($t['type'] ?? null) === 'total')), 0, 'amount');
        self::assertIsInt($total);
        self::assertGreaterThanOrEqual(2500, $total);

        $key = 'key-' . uniqid();
        $buyer = ['line_items' => $create['line_items'], 'buyer' => ['email' => 'shopper@example.com', 'first_name' => 'Ada', 'last_name' => 'Lovelace']];
        $ready = $this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, $buyer, $key);
        self::assertSame(200, $ready->get_status(), (string) wp_json_encode($ready->get_data()));
        $ready = $this->body($ready);
        self::assertSame('requires_escalation', $ready['status'] ?? null, 'all set but the payment, which the buyer makes');
        self::assertContains('requires_buyer_input', array_column(\is_array($ready['messages'] ?? null) ? $ready['messages'] : [], 'severity'));
        $continue = $ready['continue_url'] ?? null;
        self::assertIsString($continue);
        parse_str((string) wp_parse_url($continue, \PHP_URL_QUERY), $query);
        self::assertSame($this->handoverOf($id), $query[WordPressAgentEndpoints::SESSION] ?? null);
        self::assertStringNotContainsString(substr($id, 4), $continue, 'the buyer\'s link does not say the id the agent opens the session by');

        $again = $this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, $buyer, $key);
        self::assertSame($ready, $this->body($again), 'the same key and body: the same answer');
        self::assertSame(409, $this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, ['line_items' => $create['line_items']], $key)->get_status(), 'the same key, another body');

        // The link gives the buyer the cart, whose checkout starts with what the agent gave.
        $checkouts = self::kernel()->container()->get(AgentCheckouts::class);
        \assert($checkouts instanceof AgentCheckouts);
        $token = $checkouts->handover($this->handoverOf($id));
        self::assertIsString($token);
        $reads = self::kernel()->container()->get(CartReads::class);
        \assert($reads instanceof CartReads);
        $placing = self::kernel()->container()->get(CartPlacing::class);
        \assert($placing instanceof CartPlacing);
        $cartId = $reads->contents(new CartOwner($token))?->cartId;
        self::assertIsInt($cartId);
        self::assertSame(['email' => 'shopper@example.com', 'billing' => ['first_name' => 'Ada', 'last_name' => 'Lovelace']], $checkouts->given($cartId));

        // PLAN 695: the buyer opening the link is counted once for the session, however often they open it.
        $checkouts->handed($this->handoverOf($id));
        $again = self::kernel()->container()->get(AgentCheckouts::class);
        \assert($again instanceof AgentCheckouts);
        $again->handed($this->handoverOf($id));
        self::assertSame(['1', '1'], array_values((array) $this->db()->get_row("SELECT SUM(started), SUM(handed) FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'", ARRAY_A)));

        // Completing is the buyer's: the agent is told where.
        $complete = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions/' . $id . '/complete', [], 'key-' . uniqid()));
        self::assertSame('requires_escalation', $complete['status'] ?? null);

        // The buyer places the order from the cart, at the shop's checkout.
        $order = $this->ordered();
        $placing->placing($cartId, $order);
        $done = $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $id));
        self::assertSame('completed', $done['status'] ?? null);
        self::assertSame((string) $order, self::at($done, 'order', 'id'));
        self::assertArrayNotHasKey('continue_url', $done);
        // Whoever holds the session's id made it, and need not be the buyer: the order is found at the shop by its
        // number and email, and no link that opens the receipt is given.
        $link = self::at($done, 'order', 'permalink_url');
        self::assertIsString($link);
        self::assertStringNotContainsString('?', $link, 'no token in it');

        // A key is its caller's for its session: sent for another session, it is not answered with this one's.
        $other = $this->ucpRequest('PUT', '/ucp/checkout-sessions/chk_' . str_repeat('0', 32), $buyer, $key);
        self::assertNotSame($ready, $this->body($other), 'the answer kept for the first session, with its buyer');
        $elsewhere = $this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, $buyer, $key, self::OLD_AGENT);
        self::assertNotSame($ready, $this->body($elsewhere), 'nor is another agent');
    }

    /**
     * PLAN 667: a browser that holds a filled cart of its own keeps it when it opens the agent's link, with the
     * agent's items added; the session follows the cart, which is no longer the agent's to change.
     */
    public function testABrowserWithACartOfItsOwnKeepsItAndGetsTheAgentsItems(): void
    {
        $this->actAs('administrator');
        $own = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Own lamp ' . uniqid(), 'post_status' => 'publish']);
        self::assertIsInt($own);
        $this->posts[] = $own;
        self::assertSame(200, $this->request('PUT', "/products/{$own}", ['price' => '30', 'type' => 'virtual', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        wp_set_current_user(0);
        $adding = self::kernel()->container()->get(CartAdding::class);
        \assert($adding instanceof CartAdding);
        $reads = self::kernel()->container()->get(CartReads::class);
        \assert($reads instanceof CartReads);
        $joins = self::kernel()->container()->get(CartJoins::class);
        \assert($joins instanceof CartJoins);
        $checkouts = self::kernel()->container()->get(AgentCheckouts::class);
        \assert($checkouts instanceof AgentCheckouts);
        $browser = $adding->add(new CartOwner(null), new AddToCart($own, quantity: 2))->newToken;
        self::assertIsString($browser);
        $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]], 'buyer' => ['email' => 'shopper@example.com']], 'key-' . uniqid()));
        $id = $made['id'] ?? null;
        self::assertIsString($id);
        $token = $checkouts->handover($this->handoverOf($id));
        self::assertIsString($token);

        self::assertTrue($joins->joinTo($token, new CartOwner($browser)));

        $cart = $reads->contents(new CartOwner($browser));
        self::assertNotNull($cart, 'the browser\'s cart, under the token it had');
        self::assertSame([$own, $this->product], array_map(static fn(CartLineView $line): int => $line->productId, $reads->cart(new CartOwner($browser))->cart->lines), 'its own, then the agent\'s');
        self::assertNull($reads->contents(new CartOwner($token)), 'the agent\'s cart is gone into it');
        self::assertFalse($joins->joinTo($token, new CartOwner($browser)), 'once');
        self::assertNull($checkouts->handover($this->handoverOf($id)), 'the link gives no cart again');
        self::assertTrue($checkouts->isWithBuyer($this->handoverOf($id)), 'it opens their checkout');
        self::assertSame('shopper@example.com', $checkouts->given($cart->cartId)['email'] ?? null, 'which starts with what the agent gave');

        $seen = $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $id));
        self::assertSame(['prod_' . $this->product], array_map(static fn(mixed $l): mixed => self::at($l, 'item', 'id'), self::list($seen['line_items'] ?? null)), 'the agent sees what it put in, not what the browser held');
        $changed = $this->body($this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 5]]], 'key-' . uniqid()));
        self::assertContains('checkout_closed', array_column(self::list($changed['messages'] ?? null), 'code'), 'nor changes it');
        self::assertCount(2, $reads->contents(new CartOwner($browser))->lines ?? []);

        // A browser with no cart, or an empty one, is given the agent's as it is.
        $other = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]], 'key-' . uniqid()));
        self::assertIsString($other['id'] ?? null);
        $second = $checkouts->handover($this->handoverOf($other['id']));
        self::assertIsString($second);
        self::assertFalse($joins->joinTo($second, new CartOwner(null)));
        self::assertFalse($joins->joinTo($second, new CartOwner($second)), 'nor is a cart joined to itself');
        self::assertNotNull($reads->contents(new CartOwner($second)));
    }

    public function testABuyerWhoLogsInWithTheCartTakesTheSessionAlong(): void
    {
        $this->actAs('administrator');
        $own = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Own lamp ' . uniqid(), 'post_status' => 'publish']);
        self::assertIsInt($own);
        $this->posts[] = $own;
        self::assertSame(200, $this->request('PUT', "/products/{$own}", ['price' => '30', 'type' => 'virtual', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        wp_set_current_user(0);
        $user = wp_insert_user(['user_login' => 'agent-buyer-' . uniqid(), 'user_email' => uniqid() . '@buyer.example', 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
        self::assertIsInt($user);
        try {
            $adding = self::kernel()->container()->get(CartAdding::class);
            \assert($adding instanceof CartAdding);
            $claims = self::kernel()->container()->get(CartChanges::class);
            \assert($claims instanceof CartChanges);
            $reads = self::kernel()->container()->get(CartReads::class);
            \assert($reads instanceof CartReads);
            $placing = self::kernel()->container()->get(CartPlacing::class);
            \assert($placing instanceof CartPlacing);
            // What the buyer's account cart held before.
            $adding->add(new CartOwner(null, $user), new \OrillaCart\Cart\Application\Dto\AddToCart($own, [], 1));

            $body = ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 2]], 'buyer' => ['email' => 'shopper@example.com']];
            $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', $body, 'key-' . uniqid()));
            $id = $made['id'] ?? null;
            self::assertIsString($id);
            self::assertSame('requires_escalation', $made['status'] ?? null);
            $checkouts = self::kernel()->container()->get(AgentCheckouts::class);
            \assert($checkouts instanceof AgentCheckouts);
            $token = $checkouts->handover($this->handoverOf($id));
            self::assertIsString($token);

            // The buyer opens the link logged in: reading the cart changes nothing, the page claims it (ClaimedCart)
            // and the agent's cart joins their account's.
            self::assertCount(1, $reads->contents(new CartOwner($token, $user))->lines ?? []);
            self::assertSame($token, $checkouts->handover($this->handoverOf($id)), 'not claimed by reading it');
            $claimed = $claims->claim(new CartOwner($token, $user));
            self::assertIsString($claimed);
            $merged = $reads->contents(new CartOwner($claimed, $user));
            self::assertNotNull($merged);
            self::assertCount(2, $merged->lines);
            self::assertNull($checkouts->handover($this->handoverOf($id)), 'the cart has a new token, which the link does not hand out');
            self::assertTrue($checkouts->isWithBuyer($this->handoverOf($id)), 'the link opens their checkout');
            self::assertSame('shopper@example.com', $checkouts->given($merged->cartId)['email'] ?? null, 'their checkout starts with what the agent gave');

            $seen = $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $id));
            self::assertSame('requires_escalation', $seen['status'] ?? null, 'the session is not lost: it waits for the buyer');
            self::assertSame(['prod_' . $this->product], array_map(static fn(mixed $l): mixed => self::at($l, 'item', 'id'), self::list($seen['line_items'] ?? null)), 'the agent sees what it put in, not what the account held');
            self::assertSame(self::list($made['totals'] ?? null), self::list($seen['totals'] ?? null));
            self::assertIsString($seen['continue_url'] ?? null);

            $changed = $this->body($this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]], 'key-' . uniqid()));
            self::assertContains('checkout_closed', array_column(self::list($changed['messages'] ?? null), 'code'), 'the account\'s cart is not the agent\'s to change');
            self::assertCount(2, $reads->contents(new CartOwner(null, $user))->lines ?? []);

            // The order placed from the account's cart completes it.
            $order = $this->ordered();
            $placing->placing($merged->cartId, $order);
            $done = $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $id));
            self::assertSame('completed', $done['status'] ?? null);
            self::assertSame((string) $order, self::at($done, 'order', 'id'));
        } finally {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($user);
        }
    }

    /**
     * PLAN 1010: an agent's change that read the session just before the buyer took its cart (the session not yet
     * marked theirs) leaves the buyer's cart as it is: the cart is emptied only while it is still the visitor's.
     */
    public function testAnAgentsChangeAtTheMomentTheBuyerTakesTheCartLeavesItTheirs(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $user = wp_insert_user(['user_login' => 'agent-race-' . uniqid(), 'user_email' => uniqid() . '@buyer.example', 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
        self::assertIsInt($user);
        try {
            $claims = self::kernel()->container()->get(CartChanges::class);
            \assert($claims instanceof CartChanges);
            $reads = self::kernel()->container()->get(CartReads::class);
            \assert($reads instanceof CartReads);
            $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 2]], 'buyer' => ['email' => 'shopper@example.com']], 'key-' . uniqid()));
            $id = $made['id'] ?? null;
            self::assertIsString($id);
            $checkouts = self::kernel()->container()->get(AgentCheckouts::class);
            \assert($checkouts instanceof AgentCheckouts);
            $token = $checkouts->handover($this->handoverOf($id));
            self::assertIsString($token);
            $claimed = $claims->claim(new CartOwner($token, $user));
            self::assertIsString($claimed);
            // The agent's request read the session before the buyer's sign-in marked it theirs.
            $wpdb->update("{$wpdb->prefix}orillacart_agent_checkouts", ['claimed' => 0], ['id' => $id]);

            $changed = $this->body($this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]], 'key-' . uniqid()));
            self::assertContains('checkout_closed', array_column(self::list($changed['messages'] ?? null), 'code'), (string) wp_json_encode($changed));
            $this->ucpRequest('POST', '/ucp/checkout-sessions/' . $id . '/cancel', [], 'key-' . uniqid());
            $theirs = $reads->contents(new CartOwner($claimed, $user));
            self::assertNotNull($theirs);
            self::assertSame([2], array_column($theirs->lines, 'quantity'), 'the buyer\'s cart as they took it');
        } finally {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($user);
        }
    }

    public function testAnAgentCancelsAndTheCapabilitiesAreItsProfilesAndOff(): void
    {
        $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]], 'key-' . uniqid()));
        $id = $made['id'] ?? null;
        self::assertIsString($id);
        $canceled = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions/' . $id . '/cancel', [], 'key-' . uniqid()));
        self::assertSame('canceled', $canceled['status'] ?? null);
        self::assertSame([], $canceled['line_items'] ?? null, 'its cart emptied');

        $unknown = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_999999999'], 'quantity' => 1]]], 'key-' . uniqid()));
        self::assertSame('error', self::at($unknown, 'ucp', 'status'), 'nothing could be put in a cart');
        self::assertSame('item_unavailable', self::at($unknown, 'messages', 0, 'code'));

        $old = $this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'Agent guide'], null, self::OLD_AGENT);
        self::assertSame(200, $old->get_status());
        self::assertSame('capabilities_incompatible', self::at($this->body($old), 'messages', 0, 'code'));
        self::assertSame(424, $this->ucpRequest('POST', '/ucp/catalog/search', [], null, 'https://nowhere.invalid/profile.json')->get_status());
        self::assertSame(400, $this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => []])->get_status(), 'a change names its idempotency key');

        update_option(OptionAgentCommerceSwitch::OPTION, '0');
        self::assertSame(404, $this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'x'])->get_status(), 'off until the owner switches it on');
    }

    /**
     * PLAN 677: a product sold in variations says what is chosen (its options), each variant which of them it is
     * and whether it can be bought; categories are named by path, and the search takes that path and "in stock only".
     */
    public function testAProductsOptionsAndCategoryPathAreInTheCatalogue(): void
    {
        $this->actAs('administrator');
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Agent lamp ' . uniqid(), 'post_status' => 'publish']);
        self::assertIsInt($post);
        $this->posts[] = $post;
        $saved = $this->request('PUT', "/products/{$post}", ['price' => '30', 'stock_mode' => 'always_available', 'attributes' => [['name' => 'Shade', 'required' => true, 'options' => [['name' => 'Green'], ['name' => 'Brass']]]]], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        $optionIds = array_column(self::list(self::at($this->data($saved), 'offered', 0, 'options')), 'id');
        self::assertCount(2, $optionIds);
        [$green, $brass] = $optionIds;
        self::assertIsInt($green);
        self::assertIsInt($brass);
        self::assertSame(201, $this->request('POST', "/products/{$post}/variations", ['option_ids' => [$green], 'price' => '30', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        self::assertSame(201, $this->request('POST', "/products/{$post}/variations", ['option_ids' => [$brass], 'price' => '34', 'stock_mode' => 'unavailable'], nonce: true)->get_status());
        // Names with what a path is written with, and what WordPress keeps encoded (PLAN 1102).
        $names = ['Agent lighting & co ' . uniqid(), 'Desk > lamps ' . uniqid()];
        $parent = wp_insert_term($names[0], ProductCategoryTaxonomy::NAME);
        self::assertIsArray($parent);
        $child = wp_insert_term($names[1], ProductCategoryTaxonomy::NAME, ['parent' => max(0, (int) $parent['term_id'])]);
        self::assertIsArray($child);
        try {
            wp_set_object_terms($post, [(int) $child['term_id']], ProductCategoryTaxonomy::NAME);
            $runner = self::kernel()->container()->get(JobRunner::class);
            self::assertInstanceOf(JobRunner::class, $runner);
            while ($runner->work(['search'], 100, 'test')->count() > 0);
            wp_set_current_user(0);
            $path = TermNames::path($names);

            $found = $this->body($this->ucpRequest('POST', '/ucp/catalog/search', ['filters' => ['categories' => [$path], 'in_stock' => true]]));
            $product = self::at($found, 'products', 0);
            self::assertSame('prod_' . $post, self::at($product, 'id'), 'found by the path a product names its category by');
            self::assertSame([['value' => $path, 'taxonomy' => 'merchant']], self::at($product, 'categories'));
            self::assertSame([['name' => 'Shade', 'values' => [['id' => (string) $green, 'label' => 'Green'], ['id' => (string) $brass, 'label' => 'Brass']]]], self::at($product, 'options'));
            self::assertSame(
                [[[['name' => 'Shade', 'id' => (string) $green, 'label' => 'Green']], ['available' => true, 'status' => 'in_stock']], [[['name' => 'Shade', 'id' => (string) $brass, 'label' => 'Brass']], ['available' => false, 'status' => 'out_of_stock']]],
                array_map(static fn(mixed $variant): array => [self::at($variant, 'options'), self::at($variant, 'availability')], self::list(self::at($product, 'variants'))),
            );
            self::assertArrayNotHasKey('rating', self::list($product), 'no stars without reviews');

            $simple = self::at($this->body($this->ucpRequest('POST', '/ucp/catalog/lookup', ['ids' => ['prod_' . $this->product]])), 'products', 0);
            self::assertArrayNotHasKey('options', self::list($simple), 'a product sold one way has nothing to choose');
            self::assertSame(['available' => true, 'status' => 'in_stock'], self::at($simple, 'variants', 0, 'availability'));
            self::assertSame([['id' => 'prod_' . $this->product, 'match' => 'exact']], self::at($simple, 'variants', 0, 'inputs'), 'PLAN 675: which id of the request gave the variant');

            $variantId = self::at($product, 'variants', 1, 'id');
            self::assertIsString($variantId);
            $one = self::at($this->body($this->ucpRequest('POST', '/ucp/catalog/lookup', ['ids' => [$variantId]])), 'products', 0, 'variants');
            self::assertSame([[$variantId, [['id' => $variantId, 'match' => 'exact']]]], array_map(static fn(mixed $variant): array => [self::at($variant, 'id'), self::at($variant, 'inputs')], self::list($one)), 'a variant asked for comes alone');
            $all = self::at($this->body($this->ucpRequest('POST', '/ucp/catalog/lookup', ['ids' => ['prod_' . $post, $variantId]])), 'products', 0, 'variants');
            self::assertSame(
                [[['id' => 'prod_' . $post, 'match' => 'featured']], [['id' => $variantId, 'match' => 'exact'], ['id' => 'prod_' . $post, 'match' => 'featured']]],
                array_map(static fn(mixed $variant): mixed => self::at($variant, 'inputs'), self::list($all)),
                'the product asked for comes with all it is sold as',
            );
        } finally {
            wp_delete_term((int) $child['term_id'], ProductCategoryTaxonomy::NAME);
            wp_delete_term((int) $parent['term_id'], ProductCategoryTaxonomy::NAME);
        }
    }

    /**
     * PLAN 1022: an agent narrows a search as a shopper does beside the product list: by brand, and by the
     * shop's own filters, named as shoppers see them or as a product's options are. What the shop has not finds
     * nothing.
     */
    public function testAnAgentNarrowsASearchByBrandAndTheShopsFilters(): void
    {
        $this->actAs('administrator');
        $mark = uniqid();
        $made = [];
        foreach (['Matte', 'Gloss'] as $finish) {
            $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => "Agent tile {$finish} {$mark}", 'post_status' => 'publish']);
            self::assertIsInt($post);
            $this->posts[] = $post;
            $saved = $this->request('PUT', "/products/{$post}", ['price' => '8', 'stock_mode' => 'always_available', 'attributes' => [['name' => "Finish {$mark}", 'options' => [['name' => $finish]]]]], nonce: true);
            self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
            $made[$finish] = 'prod_' . $post;
        }
        $brand = wp_insert_term("Tilers {$mark}", ProductBrandTaxonomy::NAME);
        self::assertIsArray($brand);
        $filter = $this->request('POST', '/search-filters', ['label' => "Surface {$mark}", 'key' => 'surface_' . $mark, 'attributes' => ["Finish {$mark}"]], nonce: true);
        self::assertSame(201, $filter->get_status(), (string) wp_json_encode($filter->get_data()));
        $filterId = self::at($this->data($filter), 'id');
        self::assertIsInt($filterId);
        try {
            wp_set_object_terms((int) substr($made['Gloss'], 5), [(int) $brand['term_id']], ProductBrandTaxonomy::NAME);
            $runner = self::kernel()->container()->get(JobRunner::class);
            self::assertInstanceOf(JobRunner::class, $runner);
            while ($runner->work(['search'], 100, 'test')->count() > 0);
            wp_set_current_user(0);
            $found = fn(array $filters): array => array_map(
                static fn(mixed $product): mixed => self::at($product, 'id'),
                self::list(self::at($this->body($this->ucpRequest('POST', '/ucp/catalog/search', ['query' => "tile {$mark}", 'filters' => $filters])), 'products')),
            );

            self::assertEqualsCanonicalizing(array_values($made), $found([]));
            self::assertSame([$made['Matte']], $found(['options' => ["Surface {$mark}" => ['Matte']]]), 'by the name shoppers see');
            self::assertSame([$made['Gloss']], $found(['options' => ["finish {$mark}" => 'gloss']]), 'by the name the product\'s option carries, in any case');
            self::assertEqualsCanonicalizing(array_values($made), $found(['options' => ["Surface {$mark}" => ['Matte', 'Gloss']]]), 'any of the values');
            self::assertSame([$made['Gloss']], $found(['brands' => ["Tilers {$mark}"]]));
            self::assertSame([], $found(['brands' => ["Tilers {$mark}"], 'options' => ["Surface {$mark}" => ['Matte']]]), 'every filter holds together');
            self::assertSame([], $found(['brands' => ['No such brand ' . $mark]]), 'an unknown brand finds nothing, never everything');
            self::assertSame([], $found(['options' => ['No such filter ' . $mark => ['Matte']]]), 'and so does an unknown filter');
        } finally {
            $this->actAs('administrator');
            $this->request('DELETE', "/search-filters/{$filterId}", nonce: true);
            wp_delete_term((int) $brand['term_id'], ProductBrandTaxonomy::NAME);
            wp_set_current_user(0);
        }
    }

    /**
     * PLAN 678: a product the buyer must make choices for (an option to pick, a text to give) cannot be put in a
     * cart by an agent yet: it is refused with where the buyer orders it, never added without its choices.
     */
    public function testAProductThatNeedsChoicesIsLeftToTheBuyerOnItsPage(): void
    {
        $this->actAs('administrator');
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Agent mug ' . uniqid(), 'post_status' => 'publish']);
        self::assertIsInt($post);
        $this->posts[] = $post;
        $saved = $this->request('PUT', "/products/{$post}", ['price' => '9', 'type' => 'virtual', 'stock_mode' => 'always_available', 'attributes' => [['name' => 'Colour', 'required' => true, 'options' => [['name' => 'Red'], ['name' => 'Blue']]]]], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        wp_set_current_user(0);

        $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $post], 'quantity' => 1], ['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]], 'key-' . uniqid()));
        $refusal = array_values(array_filter(self::list($made['messages'] ?? null), static fn(mixed $said): bool => \is_array($said) && ($said['code'] ?? null) === 'item_unavailable'));
        self::assertCount(1, $refusal);
        self::assertSame(['error', 'recoverable', '$.line_items[0]'], [self::at($refusal, 0, 'type'), self::at($refusal, 0, 'severity'), self::at($refusal, 0, 'path')]);
        $content = self::at($refusal, 0, 'content');
        self::assertIsString($content);
        self::assertStringContainsString((string) get_permalink($post), $content, 'where the buyer orders it');
        self::assertSame(['prod_' . $this->product], array_map(static fn(mixed $line): mixed => self::at($line, 'item', 'id'), self::list($made['line_items'] ?? null)), 'the rest of the cart is made');

        // PLAN 1021: the catalogue says so before the agent tries, of that product alone, with where it is ordered.
        $found = $this->body($this->ucpRequest('POST', '/ucp/catalog/lookup', ['ids' => ['prod_' . $this->product, 'prod_' . $post]]));
        self::assertNull(UcpSchemas::wrongAnswer('/ucp/catalog/lookup', $this->ucpRequest('POST', '/ucp/catalog/lookup', ['ids' => ['prod_' . $post]])), 'the messages are in UCP\'s shape');
        $mug = array_search('prod_' . $post, array_column(self::list($found['products'] ?? null), 'id'), true);
        self::assertIsInt($mug);
        $told = self::list($found['messages'] ?? null);
        self::assertCount(1, $told, 'nothing is said of a product an agent can order');
        self::assertSame(['info', 'buyer_input_required', '$.products[' . $mug . ']'], [self::at($told, 0, 'type'), self::at($told, 0, 'code'), self::at($told, 0, 'path')]);
        $said = self::at($told, 0, 'content');
        self::assertIsString($said);
        self::assertStringContainsString((string) get_permalink($post), $said);
    }

    /**
     * PLAN 1017: an agent that says which language the buyer reads (UCP's context.language, else Accept-Language) is
     * answered in it where the shop has it: the products' names from their translations, the shop's words in the
     * messages. A language the shop has not is answered in the shop's own. Polylang or WPML is the fake one of the
     * unit tests, put where the site's would be.
     */
    public function testTheAgentIsAnsweredInTheLanguageTheBuyerReadsWhereTheShopHasIt(): void
    {
        $german = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Agentenführer', 'post_status' => 'publish']);
        self::assertIsInt($german);
        $this->posts[] = $german;
        $languages = new FakeContentLanguages();
        $languages->translate(['en' => $this->product, 'de' => $german]);
        $container = self::kernel()->container();
        $ucp = $container->get(UcpService::class);
        self::assertInstanceOf(UcpService::class, $ucp);
        $translations = $container->get(ProductTranslations::class);
        self::assertInstanceOf(ProductTranslations::class, $translations);
        $content = new \ReflectionProperty(ProductTranslations::class, 'languages')->getValue($translations);
        self::assertInstanceOf(WordPressContentLanguages::class, $content);
        $plugin = new \ReflectionProperty(WordPressContentLanguages::class, 'plugin');
        $was = $plugin->getValue($content);
        $plugin->setValue($content, $languages);
        $words = static fn(string $translated, string $text): string => determine_locale() === 'de_DE' && $text === 'The buyer\'s email is required.' ? 'Die E-Mail-Adresse des Käufers fehlt.' : $translated;
        add_filter('gettext_orillacart', $words, 10, 2);
        $call = static fn(string $operation, array $arguments, string $accept = ''): array => $ucp->call(new UcpRequest($operation, $arguments, self::AGENT, $operation === 'create_checkout' ? 'key-' . uniqid() : null, (string) wp_json_encode($arguments), new SignedMessage('POST', 'shop.example', '/ucp', '', [], ''), null, $accept))['body'];
        $title = static fn(array $body): string => \is_string($named = self::at($body, 'products', 0, 'title')) ? $named : '';
        try {
            $ids = ['ids' => ['prod_' . $this->product]];
            self::assertSame('Agentenführer', $title($call('lookup_catalog', $ids, 'de-CH, de;q=0.9, en;q=0.5')), 'by Accept-Language');
            self::assertSame('Agentenführer', $title($call('lookup_catalog', $ids + ['context' => ['language' => 'de']], 'en')), 'context.language stands over Accept-Language');
            self::assertStringStartsWith('Agent guide', $title($call('lookup_catalog', $ids + ['context' => ['language' => 'ja']], 'de')), 'a language the shop has not: the shop\'s own, not Accept-Language either');
            self::assertStringStartsWith('Agent guide', $title($call('lookup_catalog', $ids)), 'none asked: the shop\'s own');

            $session = $call('create_checkout', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]], 'context' => ['language' => 'de-DE']]);
            self::assertSame('Agentenführer', self::at($session, 'line_items', 0, 'item', 'title'));
            self::assertContains('Die E-Mail-Adresse des Käufers fehlt.', array_column(self::list($session['messages'] ?? null), 'content'));
            self::assertSame('en_US', determine_locale(), 'the request\'s language is the site\'s again after the call');
        } finally {
            remove_filter('gettext_orillacart', $words, 10);
            $plugin->setValue($content, $was);
        }
    }

    /**
     * PLAN 1177: the language the buyer reads is kept with the session, as the shop's code for it, and the link that
     * hands the cart over opens the checkout's translation in it. A language the shop has not is not kept, and a
     * later request that names none leaves it.
     */
    public function testTheHandoverOpensTheCheckoutInTheLanguageTheBuyerReads(): void
    {
        $container = self::kernel()->container();
        $pages = $container->get(ShopPagesService::class);
        self::assertInstanceOf(ShopPagesService::class, $pages);
        $checkoutPage = $pages->pages()->checkout;
        self::assertIsInt($checkoutPage, 'the test site has a checkout page');
        $german = wp_insert_post(['post_type' => 'page', 'post_title' => 'Kasse', 'post_status' => 'publish']);
        self::assertIsInt($german);
        $this->posts[] = $german;
        $languages = new FakeContentLanguages();
        $languages->translate(['en' => $checkoutPage, 'de' => $german]);
        $translations = $container->get(ProductTranslations::class);
        self::assertInstanceOf(ProductTranslations::class, $translations);
        $content = new \ReflectionProperty(ProductTranslations::class, 'languages')->getValue($translations);
        self::assertInstanceOf(WordPressContentLanguages::class, $content);
        $plugin = new \ReflectionProperty(WordPressContentLanguages::class, 'plugin');
        $was = $plugin->getValue($content);
        $plugin->setValue($content, $languages);
        $ucp = $container->get(UcpService::class);
        self::assertInstanceOf(UcpService::class, $ucp);
        $checkouts = $container->get(AgentCheckouts::class);
        self::assertInstanceOf(AgentCheckouts::class, $checkouts);
        $asked = new \ReflectionProperty(UcpService::class, 'language')->getValue($ucp);
        self::assertInstanceOf(AskedLanguage::class, $asked);
        $settings = $container->get(SettingsService::class);
        self::assertInstanceOf(SettingsService::class, $settings);
        // The hook as the site has it; what its redirect alone needs is left unmade.
        $handover = new AgentHandover($checkouts, self::unmade(WordPressAgentEndpoints::class), new ShopLinks($pages, $settings, $translations, $content), self::unmade(ShopperCurrency::class), self::unmade(CartJoins::class), self::unmade(Shopper::class), $asked);
        $call = static fn(string $operation, array $arguments, string $accept = ''): array => $ucp->call(new UcpRequest($operation, $arguments, self::AGENT, \in_array($operation, ['create_checkout', 'update_checkout'], true) ? 'key-' . uniqid() : null, (string) wp_json_encode($arguments), new SignedMessage('POST', 'shop.example', '/ucp', '', [], ''), null, $accept))['body'];
        $items = ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]];
        try {
            $id = $call('create_checkout', $items, 'de-CH, de;q=0.9');
            $id = \is_string($id['id'] ?? null) ? $id['id'] : '';
            self::assertSame('de', $checkouts->languageOf($this->handoverOf($id)), 'by Accept-Language, as the shop names the language');
            self::assertSame(get_permalink($german), $handover->checkoutUrl($this->handoverOf($id)), 'the checkout\'s translation');

            $call('update_checkout', ['id' => $id, 'checkout' => $items + ['context' => ['language' => 'ja']]]);
            self::assertSame('de', $checkouts->languageOf($this->handoverOf($id)), 'a language the shop has not is not kept');
            $call('update_checkout', ['id' => $id, 'checkout' => $items]);
            self::assertSame('de', $checkouts->languageOf($this->handoverOf($id)), 'nor is it forgotten when none is named');

            $plain = $call('create_checkout', $items);
            $plain = \is_string($plain['id'] ?? null) ? $plain['id'] : '';
            self::assertNull($checkouts->languageOf($this->handoverOf($plain)));
            self::assertSame(get_permalink($checkoutPage), $handover->checkoutUrl($this->handoverOf($plain)), 'the shop\'s own');
            $raw = $call('create_checkout', $items + ['context' => ['language' => 'xx-evil']]);
            self::assertNull($checkouts->languageOf($this->handoverOf(\is_string($raw['id'] ?? null) ? $raw['id'] : '')), 'no tag of the agent\'s is kept as written');
        } finally {
            $plugin->setValue($content, $was);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function unmade(string $class): object
    {
        return new \ReflectionClass($class)->newInstanceWithoutConstructor();
    }

    /**
     * PLAN 670: what the shop's checkout asks besides (a checkout form's questions) is said to the agent, each as
     * the buyer's to answer, and keeps no session from being handed over.
     */
    public function testTheAgentIsToldWhatTheCheckoutWillAskTheBuyer(): void
    {
        $this->actAs('administrator');
        $form = $this->request('POST', '/forms', ['name' => 'Agent questions ' . uniqid(), 'placement' => 'checkout', 'fields' => [
            ['label' => 'Gift note', 'kind' => 'text', 'help' => 'Printed on a card'],
            ['label' => 'Wrapping', 'kind' => 'choice', 'required' => true, 'choices' => [['label' => 'Plain'], ['label' => 'Festive']]],
        ]], nonce: true);
        self::assertSame(201, $form->get_status(), (string) wp_json_encode($form->get_data()));
        $formId = $this->data($form)['id'] ?? null;
        self::assertIsInt($formId);
        wp_set_current_user(0);
        try {
            $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]], 'buyer' => ['email' => 'ada@example.com']], 'key-' . uniqid()));
            self::assertSame('requires_escalation', $made['status'] ?? null, 'a question for the buyer is no lack of the session');
            $asked = array_values(array_filter(self::list($made['messages'] ?? null), static fn(mixed $said): bool => \is_array($said) && ($said['code'] ?? null) === 'buyer_input_required' && \is_string($said['content'] ?? null) && preg_match('/: (Gift note \\(Printed|Wrapping)/', $said['content']) === 1));
            self::assertSame([
                ['type' => 'info', 'code' => 'buyer_input_required', 'content' => 'At the shop\'s checkout the buyer is also asked (optional): Gift note (Printed on a card)', 'severity' => 'requires_buyer_input'],
                ['type' => 'info', 'code' => 'buyer_input_required', 'content' => 'At the shop\'s checkout the buyer is also asked (required): Wrapping. One of: Plain, Festive', 'severity' => 'requires_buyer_input'],
            ], $asked);
            $id = $made['id'] ?? null;
            self::assertIsString($id);
            $canceled = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions/' . $id . '/cancel', [], 'key-' . uniqid()));
            self::assertNotContains('buyer_input_required', array_column(self::list($canceled['messages'] ?? null), 'code'), 'nothing is asked of a session that ended');
        } finally {
            $this->actAs('administrator');
            self::assertSame(204, $this->request('DELETE', "/forms/{$formId}", nonce: true)->get_status());
            wp_set_current_user(0);
        }
    }

    /**
     * PLAN 674: the owner says which platforms' agents may buy. One turned away is answered 403 platform_blocked
     * before its profile is read, on every operation, and is not listed among what stopped agents.
     */
    public function testTheOwnerChoosesWhichPlatformsAgentsMayBuy(): void
    {
        $was = [OptionAgentCommerceSwitch::WHICH_PLATFORMS => get_option(OptionAgentCommerceSwitch::WHICH_PLATFORMS), OptionAgentCommerceSwitch::NAMED_PLATFORMS => get_option(OptionAgentCommerceSwitch::NAMED_PLATFORMS)];
        $search = fn(string $agent = self::AGENT): \WP_REST_Response => $this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'Agent guide'], null, $agent);
        try {
            self::assertSame(200, $search()->get_status(), 'any platform, until the owner says otherwise');

            $saved = $this->choosePlatforms(['platforms' => 'except', 'platform_names' => ['https://Agent.example/profile.json']]);
            self::assertSame(['except', ['agent.example']], [$saved['platforms'] ?? null, $saved['platform_names'] ?? null], 'an address is read as its host');
            $refused = $search();
            self::assertSame([403, 'platform_blocked'], [$refused->get_status(), $this->body($refused)['code'] ?? null]);
            self::assertSame(403, $this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]], 'key-' . uniqid())->get_status());
            self::assertSame([], get_option(OptionAgentErrors::OPTION, []), 'a platform the owner turned away is no trouble to show them');
            self::assertSame(424, $search('https://nowhere.invalid/profile.json')->get_status(), 'another platform is served: its profile is asked for');

            $saved = $this->choosePlatforms(['platforms' => 'only']);
            self::assertSame(['only', ['agent.example']], [$saved['platforms'] ?? null, $saved['platform_names'] ?? null], 'the list stays when only the choice changes');
            self::assertSame(200, $search()->get_status());
            self::assertSame(403, $search('https://nowhere.invalid/profile.json')->get_status(), 'one not named is turned away before its profile is asked for');
            self::assertSame(403, $search('https://sub.agent.example/profile.json')->get_status(), 'a platform is its host exactly');

            $this->actAs('administrator');
            self::assertSame(422, $this->request('PUT', '/agent-commerce', ['platforms' => 'some'], nonce: true)->get_status());
            self::assertSame(422, $this->request('PUT', '/agent-commerce', ['platform_names' => ['not a host']], nonce: true)->get_status());
            wp_set_current_user(0);
            self::assertSame(200, $search()->get_status(), 'a refused change changed nothing');

            $this->choosePlatforms(['platforms' => 'any']);
            self::assertSame(424, $search('https://nowhere.invalid/profile.json')->get_status());
        } finally {
            wp_set_current_user(0);
            foreach ($was as $option => $value) {
                $value === false ? delete_option($option) : update_option($option, $value);
            }
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function choosePlatforms(array $body): array
    {
        $this->actAs('administrator');
        $set = $this->request('PUT', '/agent-commerce', $body, nonce: true);
        wp_set_current_user(0);
        self::assertSame(200, $set->get_status(), (string) wp_json_encode($set->get_data()));

        return $this->data($set);
    }

    /** PLAN 1009: what a checkout session answers holds the buyer's details: no cache keeps it, an error neither. */
    /**
     * PLAN 673: a request the agent signed (RFC 9421, with a key its profile publishes) is taken when the signature
     * holds for the whole of it, and refused when the body, the address or the key is not the one signed.
     */
    public function testAnAgentsSignatureIsCheckedAndTheOwnerMayAskForOne(): void
    {
        $agent = new SigningAgent();
        $this->keys = [$agent->jwk()];
        delete_transient('orillacart_ucp_agent_' . md5(self::AGENT));
        $body = ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]];
        $was = get_option(OptionAgentCommerceSwitch::SIGNATURES);
        $address = $_SERVER['REQUEST_URI'] ?? null;
        try {
            $made = $this->signedRequest($agent, 'POST', '/ucp/checkout-sessions', $body);
            self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
            $id = $this->body($made)['id'] ?? null;
            self::assertIsString($id);
            self::assertSame(200, $this->signedRequest($agent, 'GET', '/ucp/checkout-sessions/' . $id, made: $copy)->get_status(), 'a read is signed without a body');
            // PLAN 1093: the same signed request sent again, by whoever saw it on the way, is not the agent's.
            self::assertInstanceOf(\WP_REST_Request::class, $copy);
            $again = rest_do_request($copy);
            self::assertSame([401, 'signature_invalid'], [$again->get_status(), $this->body($again)['code'] ?? null], 'a copy of a signed request');

            $changed = $this->signedRequest($agent, 'POST', '/ucp/checkout-sessions', $body, sent: ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 50]]]);
            self::assertSame([400, 'digest_mismatch'], [$changed->get_status(), $this->body($changed)['code'] ?? null], 'another body than the one signed');
            $elsewhere = $this->signedRequest($agent, 'POST', '/ucp/checkout-sessions/' . $id . '/cancel', [], signedFor: '/ucp/checkout-sessions/' . $id);
            self::assertSame([401, 'signature_invalid'], [$elsewhere->get_status(), $this->body($elsewhere)['code'] ?? null], 'signed for another address');
            // PLAN 1093: what is signed is this shop's address, whatever Host the request names: a signature copied
            // from the platform's traffic with another shop is no good here; nor one too old, nor one that says not
            // when it was made.
            $copied = $this->signedRequest($agent, 'POST', '/ucp/checkout-sessions', $body, host: 'other-shop.example');
            self::assertSame([401, 'signature_invalid'], [$copied->get_status(), $this->body($copied)['code'] ?? null], 'signed for another shop');
            $agent->at = time() - 600;
            $old = $this->signedRequest($agent, 'POST', '/ucp/checkout-sessions', $body);
            $agent->at = null;
            self::assertSame([401, 'signature_invalid'], [$old->get_status(), $this->body($old)['code'] ?? null], 'made ten minutes ago, with no end said');
            $agent->undated = true;
            $undated = $this->signedRequest($agent, 'POST', '/ucp/checkout-sessions', $body);
            $agent->undated = false;
            self::assertSame([401, 'signature_invalid'], [$undated->get_status(), $this->body($undated)['code'] ?? null], 'no created');
            $forged = $this->signedRequest(new SigningAgent($agent->keyId), 'POST', '/ucp/checkout-sessions', $body);
            self::assertSame([401, 'signature_invalid'], [$forged->get_status(), $this->body($forged)['code'] ?? null], 'another key under the agent\'s key id');
            $unknown = $this->signedRequest(new SigningAgent('nobody'), 'POST', '/ucp/checkout-sessions', $body);
            self::assertSame([401, 'key_not_found'], [$unknown->get_status(), $this->body($unknown)['code'] ?? null]);
            self::assertSame('incomplete', $this->body($this->signedRequest($agent, 'GET', '/ucp/checkout-sessions/' . $id))['status'] ?? null, 'nothing a refused request asked for was done');
            // PLAN 1331: a session a signed request made is no session to an unsigned one, which is taken still for its own.
            self::assertSame(404, $this->ucpRequest('GET', '/ucp/checkout-sessions/' . $id)->get_status());
            self::assertSame(201, $this->ucpRequest('POST', '/ucp/checkout-sessions', $body, 'key-' . uniqid())->get_status());

            $this->actAs('administrator');
            $set = $this->request('PUT', '/agent-commerce', ['signatures_required' => true], nonce: true);
            self::assertSame([200, true, true], [$set->get_status(), $this->data($set)['signatures_required'] ?? null, $this->data($set)['on'] ?? null], (string) wp_json_encode($set->get_data()));
            wp_set_current_user(0);
            $unsigned = $this->ucpRequest('POST', '/ucp/checkout-sessions', $body, 'key-' . uniqid());
            self::assertSame([401, 'signature_missing'], [$unsigned->get_status(), $this->body($unsigned)['code'] ?? null]);
            self::assertSame(201, $this->signedRequest($agent, 'POST', '/ucp/checkout-sessions', $body)->get_status());

            // Over MCP the same fields sign the JSON-RPC message, and a refusal is in the HTTP status too.
            $message = ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => 'get_checkout', 'arguments' => ['id' => $id, 'meta' => ['ucp-agent' => ['profile' => self::AGENT]]]]];
            $read = $this->signedRequest($agent, 'POST', '/ucp/mcp', $message, idempotent: false);
            self::assertSame([200, $id], [$read->get_status(), self::at($this->body($read), 'result', 'structuredContent', 'id')], (string) wp_json_encode($read->get_data()));
            $refused = $this->signedRequest(new SigningAgent($agent->keyId), 'POST', '/ucp/mcp', $message, idempotent: false);
            self::assertSame([401, -32000, 'signature_invalid'], [$refused->get_status(), self::at($this->body($refused), 'error', 'code'), self::at($this->body($refused), 'error', 'data', 'code')]);
            $borrowed = $message;
            $borrowed['params']['arguments']['meta']['ucp-agent']['profile'] = self::OLD_AGENT;
            self::assertSame('invalid_agent', self::at($this->body($this->signedRequest($agent, 'POST', '/ucp/mcp', $borrowed, idempotent: false)), 'error', 'data', 'code'), 'its own key, another agent\'s name');
        } finally {
            $was === false ? delete_option(OptionAgentCommerceSwitch::SIGNATURES) : update_option(OptionAgentCommerceSwitch::SIGNATURES, $was);
            $_SERVER['REQUEST_URI'] = $address;
        }
    }

    /**
     * PLAN 1092: anyone may name any platform unsigned, so what such a caller met is kept under no platform's name,
     * once a minute at most, and never pushes off what proven platforms met.
     */
    public function testAnUnsignedCallersErrorsAreKeptUnderNoPlatformAndSeldom(): void
    {
        $was = get_option(OptionAgentCommerceSwitch::SIGNATURES);
        update_option(OptionAgentCommerceSwitch::SIGNATURES, 'required');
        try {
            foreach (range(1, 8) as $i) {
                $refused = $this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => []], 'key-' . uniqid(), 'https://platform-' . $i . '.example/profile');
                self::assertSame('signature_missing', $this->body($refused)['code'] ?? null);
            }
            $kept = get_option(OptionAgentErrors::OPTION, []);
            self::assertIsArray($kept);
            self::assertSame([[AgentErrors::UNPROVEN, 'signature_missing']], array_map(static fn(mixed $error): array => \is_array($error) ? [$error['platform'] ?? null, $error['code'] ?? null] : [], $kept), 'one, under no platform: eight writes were one');
        } finally {
            $was === false ? delete_option(OptionAgentCommerceSwitch::SIGNATURES) : update_option(OptionAgentCommerceSwitch::SIGNATURES, $was);
            delete_option(OptionAgentErrors::OPTION);
        }
    }

    /**
     * A request as the agent signs and sends it, the server told of its address as a web server tells it.
     *
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $sent      the body that arrives, when not the one signed
     * @param string|null               $signedFor the route it was signed for, when not the one it goes to
     * @param string|null               $host      the host it was signed for and names, when not the shop's own
     *
     * @param-out \WP_REST_Request $made the request as it was sent, to send again
     */
    private function signedRequest(SigningAgent $agent, string $method, string $route, array $body = [], ?array $sent = null, ?string $signedFor = null, bool $idempotent = true, ?string $host = null, ?\WP_REST_Request &$made = null): \WP_REST_Response
    {
        $target = static fn(string $route): string => '/' . rest_get_url_prefix() . self::NAMESPACE . $route;
        $headers = ['UCP-Agent' => 'profile="' . self::AGENT . '"'] + ($method === 'GET' ? [] : ['Content-Type' => 'application/json'] + ($idempotent ? ['Idempotency-Key' => 'key-' . uniqid()] : []));
        $encode = static fn(array $body): string => $method === 'GET' ? '' : (string) wp_json_encode($body === [] ? new \stdClass() : $body);
        // Signed for the shop's own address, which is what counts: the Host the request names is not read.
        $headers += $agent->sign($method, $host ?? SignedMessage::authorityOf(rest_url()), $target($signedFor ?? $route), $headers, $encode($body));
        $request = new \WP_REST_Request($method, self::NAMESPACE . $route);
        foreach ($headers + ['Host' => $host ?? 'shop.example', 'Request-Id' => 'req-' . uniqid()] as $name => $value) {
            $request->set_header($name, $value);
        }
        $request->set_body($encode($sent ?? $body));
        $_SERVER['REQUEST_URI'] = $target($route);
        $made = $request;

        return rest_do_request($request);
    }

    /**
     * PLAN 668: the currency the agent says the buyer prefers (UCP's context) prices the catalogue and the session
     * when the shop offers it, stays the session's on later requests, and is the buyer's at the shop's checkout.
     */
    public function testTheCurrencyTheAgentAsksForIsTheSessionsWhenTheShopOffersIt(): void
    {
        $this->actAs('administrator');
        self::assertSame(200, $this->request('PUT', '/currencies', ['offered' => [['code' => 'USD', 'rate' => '2']]], nonce: true)->get_status());
        wp_set_current_user(0);
        $items = ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]];
        $asked = static function (): void {
            // Each request is its own: what one was priced in is not the next one's.
            unset($_COOKIE[ShopperCurrency::COOKIE]);
        };
        try {
            $found = $this->body($this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'Agent guide', 'context' => ['currency' => 'USD']]));
            $product = array_values(array_filter(self::list($found['products'] ?? null), fn(mixed $p): bool => \is_array($p) && ($p['id'] ?? null) === 'prod_' . $this->product))[0] ?? null;
            self::assertSame(['amount' => 2500, 'currency' => 'USD'], self::at($product, 'price_range', 'min'));
            $asked();
            $looked = $this->body($this->ucpRequest('POST', '/ucp/catalog/lookup', ['ids' => ['prod_' . $this->product], 'context' => ['currency' => 'usd']]));
            self::assertSame('USD', self::at($looked, 'products', 0, 'price_range', 'min', 'currency'));
            $asked();

            $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', $items + ['context' => ['currency' => 'USD', 'address_country' => 'BG', 'intent' => 'a gift']], 'key-' . uniqid()));
            self::assertSame(['USD', 2500], [$made['currency'] ?? null, self::at($made, 'line_items', 0, 'item', 'price')], (string) wp_json_encode($made));
            $id = $made['id'] ?? null;
            self::assertIsString($id);
            $asked();
            self::assertSame('USD', $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $id))['currency'] ?? null, 'it stays the session\'s');
            $asked();
            $kept = $this->body($this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $id, $items + ['context' => ['currency' => 'JPY']], 'key-' . uniqid()));
            self::assertSame(['USD', 2500], [$kept['currency'] ?? null, self::at($kept, 'line_items', 0, 'item', 'price')], 'a currency the shop does not offer changes nothing');
            $asked();
            $checkouts = self::kernel()->container()->get(AgentCheckouts::class);
            \assert($checkouts instanceof AgentCheckouts);
            self::assertSame('USD', $checkouts->currencyOf($this->handoverOf($id)), 'the buyer\'s browser gets it with the cart');

            $plain = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', $items + ['context' => ['currency' => 'JPY']], 'key-' . uniqid()));
            self::assertSame(['EUR', 1250], [$plain['currency'] ?? null, self::at($plain, 'line_items', 0, 'item', 'price')], 'the shop\'s own otherwise');
            self::assertIsString($plain['id'] ?? null);
            self::assertNull($checkouts->currencyOf($this->handoverOf($plain['id'])));
        } finally {
            $asked();
            delete_option('orillacart_currencies');
        }
    }

    /** PLAN 671: what the agent gave of the buyer is in their export, and goes when they are erased. */
    public function testABuyersSessionsAreInTheirExportAndErasedWithThem(): void
    {
        $lines = [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]];
        $ids = [];
        foreach (['Grace@Example.com', 'someone.else@example.com'] as $email) {
            $made = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => $lines], 'key-' . uniqid()));
            self::assertIsString($made['id'] ?? null);
            $set = $this->ucpRequest('PUT', '/ucp/checkout-sessions/' . $made['id'], ['line_items' => $lines, 'buyer' => ['email' => $email, 'first_name' => 'Grace', 'last_name' => 'Hopper']], 'key-' . uniqid());
            self::assertSame(200, $set->get_status(), (string) wp_json_encode($set->get_data()));
            $ids[] = $made['id'];
        }

        $exported = (string) wp_json_encode(self::privacyTool('wp_privacy_personal_data_exporters')('grace@example.com', 1));
        self::assertStringContainsString('orillacart-agent-checkout-' . $ids[0], $exported);
        self::assertStringContainsString('Grace Hopper', $exported);
        self::assertStringContainsString(self::AGENT, wp_unslash($exported));
        self::assertStringNotContainsString($ids[1], $exported, 'another buyer\'s is not hers');

        self::privacyTool('wp_privacy_personal_data_erasers')('grace@example.com', 1);

        $hers = $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $ids[0]));
        self::assertSame('canceled', $hers['status'] ?? null, 'there is no one left to hand it to');
        self::assertArrayNotHasKey('buyer', $hers);
        self::assertStringNotContainsStringIgnoringCase('grace', (string) wp_json_encode($hers));
        self::assertStringNotContainsString($ids[0], (string) wp_json_encode(self::privacyTool('wp_privacy_personal_data_exporters')('grace@example.com', 1)));
        $other = $this->body($this->ucpRequest('GET', '/ucp/checkout-sessions/' . $ids[1]));
        self::assertSame('someone.else@example.com', self::at($other, 'buyer', 'email'), 'the other buyer\'s stays');
    }

    /**
     * @param 'wp_privacy_personal_data_exporters'|'wp_privacy_personal_data_erasers' $filter
     *
     * @return callable(string, int): mixed WordPress's privacy tool of the shop
     */
    private static function privacyTool(string $filter): callable
    {
        $tools = apply_filters($filter, []);
        self::assertIsArray($tools);
        self::assertIsArray($tools['orillacart'] ?? null);
        $callback = $tools['orillacart']['callback'] ?? null;
        self::assertIsCallable($callback);

        return $callback;
    }

    public function testNoCacheKeepsWhatASessionAnswers(): void
    {
        $made = $this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]], 'buyer' => ['email' => 'shopper@example.com']], 'key-' . uniqid());
        $id = $this->body($made)['id'] ?? null;
        self::assertIsString($id);
        foreach (['made' => $made, 'read' => $this->ucpRequest('GET', '/ucp/checkout-sessions/' . $id), 'unknown' => $this->ucpRequest('GET', '/ucp/checkout-sessions/chk_' . str_repeat('0', 32)), 'mcp' => $this->mcpResponse(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])] as $what => $response) {
            self::assertSame('no-store, private', $response->get_headers()['Cache-Control'] ?? null, $what);
        }
    }

    /**
     * PLAN 1011: a change is claimed by its key before it runs: while one request with the key runs, another with
     * it changes nothing and is told to send it again; once the claim is given back, the change runs.
     */
    public function testAChangeWhoseKeyIsBeingAnsweredIsNotRunTwice(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $answers = new DatabaseIdempotentAnswers(SiteSignatures::createSecrets(), ShopDatabase::keptClaims(), new \Symfony\Component\Clock\NativeClock());
        $body = ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]];
        $key = 'key-' . uniqid();
        // As the shop writes it: the operation, the agent, no session yet, no buyer's link, the key.
        $claimed = implode('|', ['create_checkout', self::AGENT, '', '', $key]);
        // The first request has the key and is still running.
        self::assertNull($answers->claim($claimed, hash('sha256', (string) wp_json_encode($body))));
        $sessions = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_agent_checkouts");

        $second = $this->ucpRequest('POST', '/ucp/checkout-sessions', $body, $key);
        self::assertSame(409, $second->get_status(), (string) wp_json_encode($second->get_data()));
        self::assertSame('idempotency_in_progress', $this->body($second)['code'] ?? null);
        self::assertSame($sessions, (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_agent_checkouts"), 'nothing made');
        self::assertSame(409, $this->ucpRequest('POST', '/ucp/checkout-sessions', ['line_items' => []], $key)->get_status(), 'another body with the key is a conflict');

        $answers->release($claimed);
        self::assertSame(201, $this->ucpRequest('POST', '/ucp/checkout-sessions', $body, $key)->get_status(), 'given back, it runs');
        $again = $this->ucpRequest('POST', '/ucp/checkout-sessions', $body, $key);
        self::assertSame(201, $again->get_status(), 'and a retry gets its answer');
        self::assertSame($sessions + 1, (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_agent_checkouts"), 'once');
    }

    public function testTheSameOperationsAreMcpTools(): void
    {
        $listed = $this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $tools = self::at($listed, 'result', 'tools');
        self::assertIsArray($tools);
        self::assertContains('create_checkout', array_column($tools, 'name'));

        $called = $this->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'create_checkout', 'arguments' => ['meta' => ['ucp-agent' => ['profile' => self::AGENT]], 'checkout' => ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]], 'buyer' => ['email' => 'shopper@example.com']]]]]);
        $session = self::at($called, 'result', 'structuredContent');
        self::assertIsArray($session, (string) wp_json_encode($called));
        self::assertSame('requires_escalation', $session['status'] ?? null);

        $refused = $this->mcp(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'cancel_checkout', 'arguments' => ['meta' => ['ucp-agent' => ['profile' => self::AGENT]], 'id' => $session['id'] ?? '']]]);
        self::assertSame('idempotency_key_required', self::at($refused, 'error', 'data', 'code'), 'cancelling names its key');
    }

    /** @return array<string, mixed> */
    private function body(\WP_REST_Response $response): array
    {
        $body = json_decode((string) wp_json_encode($response->get_data()), true);
        self::assertIsArray($body);
        $named = [];
        foreach ($body as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }

    /** What lies at the path in a decoded answer, or null. */
    private static function at(mixed $value, int|string ...$path): mixed
    {
        foreach ($path as $step) {
            $value = \is_array($value) ? ($value[$step] ?? null) : null;
        }

        return $value;
    }

    /** @return array<mixed> */
    private static function list(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    private function ucp(): UcpService
    {
        $ucp = self::kernel()->container()->get(UcpService::class);
        \assert($ucp instanceof UcpService);

        return $ucp;
    }

    /** @param array<string, mixed> $body */
    private function ucpRequest(string $method, string $route, array $body = [], ?string $key = null, string $agent = self::AGENT): \WP_REST_Response
    {
        $request = new \WP_REST_Request($method, self::NAMESPACE . $route);
        $request->set_header('UCP-Agent', 'profile="' . $agent . '"');
        $request->set_header('Request-Id', 'req-' . uniqid());
        if ($key !== null) {
            $request->set_header('Idempotency-Key', $key);
        }
        if ($method !== 'GET') {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body === [] ? new \stdClass() : $body));
        }
        $response = rest_do_request($request);
        // PLAN 675: every answer is what UCP's published schema says it is.
        self::assertNull(UcpSchemas::wrongAnswer($route, $response), "{$method} {$route}");

        return $response;
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    private function mcp(array $message): array
    {
        $request = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/mcp');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode($message));
        return $this->body(rest_do_request($request));
    }

    /** @param array<string, mixed> $message */
    private function mcpResponse(array $message): \WP_REST_Response
    {
        $request = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/mcp');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode($message));

        return rest_do_request($request);
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Agents\Application\UcpService;
use OrillaCart\Agents\Infrastructure\WordPress\Hooks\AgentLinkConsent;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentCommerceSwitch;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentErrors;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentLinkSettings;
use OrillaCart\Agents\Infrastructure\WordPress\WordPressAgentEndpoints;
use OrillaCart\Cart\Application\CartAdding;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;
use OrillaCart\Integrations\Domain\OAuthError;
use OrillaCart\Jobs\Application\JobRunner;

/**
 * Design 76: a buyer links their account to a platform whose agents shop for them. The owner allows linking and
 * names the platforms; the buyer says yes; the platform changes the code for tokens; a request with the token is
 * the customer's: their prices, their contact and saved address, their orders, and a session only that link
 * opens. The buyer, a changed password, and the owner each take it back.
 */
final class AgentLinkingTest extends RestTestCase
{
    private const string AGENT = 'https://agent.example/profile.json';
    private const string CLIENT = 'https://platform.example/oauth/client.json';
    private const string REDIRECT = 'https://platform.example/callback';

    /** @var list<int> */
    private array $posts = [];
    /** @var list<int> */
    private array $users = [];
    private int $product;
    private int $customer;
    private ?int $group = null;
    private string $started = '';
    /** @var (\Closure(mixed, array<mixed>, string): mixed)|null */
    private ?\Closure $web = null;
    /** @var array<string, mixed> */
    private array $options = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->started = gmdate('Y-m-d H:i:s');
        $this->actAs('administrator');
        foreach ([OptionAgentCommerceSwitch::OPTION => '1', OptionAgentLinkSettings::OPTION => '1', OptionAgentLinkSettings::PLATFORMS => ['platform.example']] as $option => $value) {
            $this->options[$option] = get_option($option);
            update_option($option, $value);
        }
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Linked guide ' . uniqid(), 'post_status' => 'publish']);
        self::assertIsInt($post);
        $this->posts[] = $post;
        $this->product = $post;
        self::assertSame(200, $this->request('PUT', "/products/{$post}", ['price' => '12.5', 'type' => 'virtual', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work(['search'], 100, 'test')->count() > 0);
        $this->customer = $this->newCustomer('ada');
        // Customers of the trade group pay a tenth less.
        $group = $this->data($this->request('POST', '/customer-groups', ['name' => 'Trade ' . uniqid()], nonce: true))['id'] ?? null;
        self::assertIsInt($group);
        $this->group = $group;
        self::assertSame(201, $this->request('POST', '/price-rules', ['name' => 'Trade', 'tiers' => [['min_quantity' => 1, 'kind' => 'percent', 'value' => '10']], 'group_ids' => [$group]], nonce: true)->get_status());
        self::assertSame(200, $this->request('PUT', "/customers/{$this->customer}/groups", ['group_ids' => [$group]], nonce: true)->get_status());
        wp_set_current_user($this->customer);
        $saved = $this->request('POST', '/account/addresses', ['address' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'], 'billing' => true, 'shipping' => true], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        $this->web = static function (mixed $pre, array $args, string $url): mixed {
            $capabilities = [];
            foreach (array_keys(Ucp::CAPABILITIES) as $name) {
                $capabilities[$name] = [['version' => Ucp::VERSION]];
            }
            $body = match ($url) {
                self::AGENT => ['ucp' => ['version' => Ucp::VERSION, 'capabilities' => $capabilities]],
                self::CLIENT => ['client_id' => self::CLIENT, 'client_name' => 'Shopping Helper', 'redirect_uris' => [self::REDIRECT], 'token_endpoint_auth_method' => 'none'],
                default => null,
            };

            // The client's document is not kept by the shop: the test leaves nothing of it behind.
            return $body === null ? $pre : ['headers' => $url === self::CLIENT ? ['cache-control' => 'no-store'] : [], 'body' => (string) wp_json_encode($body), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        };
        add_filter('pre_http_request', $this->web, 10, 3);
        delete_transient('orillacart_ucp_agent_' . md5(self::AGENT));
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        if ($this->web !== null) {
            remove_filter('pre_http_request', $this->web, 10);
        }
        $this->actAs('administrator');
        if ($this->group !== null) {
            foreach (\is_array($rules = $this->data($this->request('GET', '/price-rules'))['rules'] ?? null) ? $rules : [] as $rule) {
                if (\is_array($rule) && ($rule['group_ids'] ?? null) === [$this->group] && \is_int($rule['id'] ?? null)) {
                    $this->request('DELETE', '/price-rules/' . $rule['id'], nonce: true);
                }
            }
            $this->request('DELETE', "/customer-groups/{$this->group}", nonce: true);
        }
        require_once ABSPATH . 'wp-admin/includes/user.php';
        $db = $this->db();
        foreach ($this->users as $user) {
            $db->query((string) $db->prepare('DELETE FROM %i WHERE customer_id = %d', $db->prefix . 'orillacart_agent_links', $user));
            $db->query((string) $db->prepare('DELETE FROM %i WHERE customer_id = %d', $db->prefix . 'orillacart_agent_checkouts', $user));
            $db->query((string) $db->prepare('DELETE FROM %i WHERE customer_id = %d', $db->prefix . 'orillacart_carts', $user));
            wp_delete_user($user);
        }
        $db->query((string) $db->prepare('DELETE FROM %i WHERE agent = %s AND created_at >= %s', $db->prefix . 'orillacart_agent_checkouts', self::AGENT, $this->started));
        $db->query("DELETE FROM {$db->prefix}orillacart_agent_activity WHERE platform LIKE '%agent.example'");
        foreach ($this->options as $option => $was) {
            $was === false ? delete_option($option) : update_option($option, $was);
        }
        delete_option(OptionAgentErrors::OPTION);
        delete_transient('orillacart_ucp_agent_' . md5(self::AGENT));
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function testABuyerLinksTheirAccountAndTheAgentShopsAsThem(): void
    {
        $links = $this->links();
        // The shop says it links accounts, and where: its profile, and the sign-in's metadata where platforms look.
        $profile = json_decode((string) wp_json_encode($this->ucp()->profile()), true);
        self::assertSame(AgentLinks::SCOPES, array_keys(self::list(self::at($profile, 'ucp', 'capabilities', AgentLinks::CAPABILITY, 0, 'config', 'scopes'))));
        $metadata = $this->data($this->request('GET', '/ucp/oauth/.well-known/oauth-authorization-server'));
        $issuer = $metadata['issuer'] ?? null;
        self::assertIsString($issuer);
        self::assertStringEndsWith('/ucp/oauth', $issuer);
        self::assertSame([['S256'], true, AgentLinks::SCOPES, ['none']], [$metadata['code_challenge_methods_supported'] ?? null, $metadata['authorization_response_iss_parameter_supported'] ?? null, $metadata['scopes_supported'] ?? null, $metadata['token_endpoint_auth_methods_supported'] ?? null]);
        self::assertSame([$issuer], $links->protectedResource()['authorization_servers']);

        // The buyer's yes is a code, sent back with who answers (RFC 9207).
        [$verifier, $challenge] = self::pkce();
        $request = $links->authorization(self::query($challenge));
        self::assertSame(['platform.example', 'Shopping Helper', AgentLinks::SCOPES], [$request->platform, $request->name, $request->scopes]);
        parse_str((string) wp_parse_url($links->approve($request, $this->customer), \PHP_URL_QUERY), $back);
        self::assertSame(['state-1', $issuer], [$back['state'] ?? null, $back['iss'] ?? null]);
        self::assertIsString($back['code'] ?? null);
        // Without the verifier the code gives nothing; with it, the tokens.
        $wrong = $this->token(['grant_type' => 'authorization_code', 'client_id' => self::CLIENT, 'redirect_uri' => self::REDIRECT, 'code' => $back['code'], 'code_verifier' => str_repeat('x', 43)]);
        self::assertSame([400, 'invalid_grant'], [$wrong->get_status(), $this->raw($wrong)['error'] ?? null]);
        $tokens = $this->linked($this->customer);
        self::assertSame(['Bearer', 3600, implode(' ', AgentLinks::SCOPES)], [$tokens['token_type'], $tokens['expires_in'], $tokens['scope']]);

        // The customer's own cart at the shop, which the agent's is no part of.
        $adding = self::kernel()->container()->get(CartAdding::class);
        \assert($adding instanceof CartAdding);
        $reads = self::kernel()->container()->get(CartReads::class);
        \assert($reads instanceof CartReads);
        $adding->add(new CartOwner(null, $this->customer), new AddToCart($this->product, [], 7));

        // A checkout with the token is the customer's: their price, who they are, where they have things sent.
        $line = ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 2]]];
        $anyone = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', $line, 'key-' . uniqid()));
        self::assertSame(2500, self::total($anyone));
        self::assertArrayNotHasKey('buyer', $anyone);
        $key = 'key-' . uniqid();
        $made = $this->ucpRequest('POST', '/ucp/checkout-sessions', $line, $key, $tokens['access_token']);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $mine = $this->body($made);
        $id = $mine['id'] ?? null;
        self::assertIsString($id);
        self::assertSame(2250, self::total($mine), 'the trade group\'s price');
        // PLAN 1020: the catalogue says the same price the session will, to the buyer's agent only.
        foreach ([[null, 1250], [$tokens['access_token'], 1125]] as [$bearer, $price]) {
            $found = $this->body($this->ucpRequest('POST', '/ucp/catalog/lookup', ['ids' => ['prod_' . $this->product]], null, $bearer));
            self::assertSame($price, self::at($found, 'products', 0, 'variants', 0, 'price', 'amount'), $bearer === null ? 'a visitor\'s price' : 'the buyer\'s own');
            $found = $this->body($this->ucpRequest('POST', '/ucp/catalog/search', ['query' => get_the_title($this->product)], null, $bearer));
            self::assertSame($price, self::at($found, 'products', 0, 'price_range', 'min', 'amount'));
        }
        self::assertSame(get_userdata($this->customer)->user_email ?? null, self::at($mine, 'buyer', 'email'));
        $checkouts = self::kernel()->container()->get(AgentCheckouts::class);
        self::assertInstanceOf(AgentCheckouts::class, $checkouts);
        // PLAN 1331: its link hands it to that customer, logged in; to anyone else it says nothing of them.
        $handover = (string) $this->db()->get_var((string) $this->db()->prepare('SELECT handover_id FROM %i WHERE id = %s', $this->db()->prefix . 'orillacart_agent_checkouts', $id));
        self::assertNull($checkouts->handover($handover));
        self::assertTrue($checkouts->isForAnother($handover, null));
        $token = $checkouts->handover($handover, $this->customer);
        self::assertIsString($token);
        $cartId = $reads->contents(new CartOwner($token))?->cartId;
        self::assertIsInt($cartId);
        self::assertSame('Sofia', self::at($checkouts->given($cartId, $this->customer), 'billing', 'city'), 'the saved address is what the shop\'s checkout starts with');
        self::assertNull($checkouts->given($cartId), 'for them alone');
        // The same key without the token is another request: it is not answered with the customer's session.
        $replayed = $this->body($this->ucpRequest('POST', '/ucp/checkout-sessions', $line, $key));
        self::assertNotSame($id, $replayed['id'] ?? null);
        self::assertArrayNotHasKey('buyer', $replayed);
        // The cart the customer has open keeps its own, and is no part of what the agent reads.
        self::assertSame([7], array_map(static fn($held): int => $held->quantity, $reads->cart(new CartOwner(null, $this->customer))->cart->lines));
        self::assertSame(2, self::at($mine, 'line_items', 0, 'quantity'));

        // Only the link opens the session: not its id alone, not another buyer's link, not a token that is none.
        $path = '/ucp/checkout-sessions/' . $id;
        self::assertSame(200, $this->ucpRequest('GET', $path, bearer: $tokens['access_token'])->get_status());
        self::assertSame(404, $this->ucpRequest('GET', $path)->get_status());
        $other = $this->linked($this->newCustomer('bo'), AgentLinks::ORDERS);
        self::assertSame(403, $this->ucpRequest('GET', $path, bearer: $other['access_token'])->get_status(), 'allowed to read orders only');
        $refused = $this->ucpRequest('POST', '/ucp/checkout-sessions', $line, 'key-' . uniqid(), $other['access_token']);
        self::assertSame([403, 'insufficient_scope'], [$refused->get_status(), $this->raw($refused)['code'] ?? null]);
        self::assertStringContainsString('error="insufficient_scope", scope="' . AgentLinks::CHECKOUT . '"', self::challenge($refused));
        $unknown = $this->ucpRequest('GET', $path, bearer: 'ual_' . str_repeat('0', 48));
        self::assertSame([401, 'identity_required'], [$unknown->get_status(), $this->raw($unknown)['code'] ?? null]);
        self::assertStringContainsString('Bearer realm="' . $issuer . '"', self::challenge($unknown));
        self::assertStringContainsString('error="invalid_token"', self::challenge($unknown));
        self::assertSame(401, $this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'guide'], bearer: 'oat_' . str_repeat('0', 48))->get_status(), 'a token the shop does not know is refused, not read as none');
        self::assertSame(200, $this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'guide'], bearer: $other['access_token'])->get_status(), 'the catalogue needs no scope');

        // A refresh gives a new pair, once; the access token it replaced is over.
        $refresh = ['grant_type' => 'refresh_token', 'client_id' => self::CLIENT, 'refresh_token' => $tokens['refresh_token']];
        $fresh = $this->raw($this->token($refresh));
        self::assertIsString($fresh['access_token'] ?? null);
        self::assertIsString($fresh['refresh_token'] ?? null);
        self::assertSame(401, $this->ucpRequest('GET', $path, bearer: $tokens['access_token'])->get_status());
        self::assertSame(200, $this->ucpRequest('GET', $path, bearer: $fresh['access_token'])->get_status(), 'the session is the link\'s, whichever token it has now');
        self::assertSame('invalid_grant', $this->raw($this->token($refresh))['error'] ?? null, 'the refresh token is used once');
        self::assertSame('invalid_grant', $this->raw($this->token(['client_id' => 'https://platform.example/other.json'] + ['grant_type' => 'refresh_token', 'refresh_token' => $fresh['refresh_token']]))['error'] ?? null, 'and by the client it was given');

        // The account page lists it; another customer cannot unlink it; its own can.
        $listed = $links->ofCustomer($this->customer);
        self::assertSame(['platform.example', AgentLinks::SCOPES], [$listed[0]['platform'] ?? null, $listed[0]['scopes'] ?? null]);
        self::assertNotNull($listed[0]['last_used_at']);
        wp_set_current_user($this->users[1]);
        self::assertSame(404, $this->request('DELETE', '/account/assistants/' . $listed[0]['id'], nonce: true)->get_status());
        wp_set_current_user($this->customer);
        $page = do_blocks('<!-- wp:orillacart/account /-->');
        self::assertStringContainsString('Assistants', $page);
        $_GET['section'] = 'assistants';
        $page = do_blocks('<!-- wp:orillacart/account /-->');
        unset($_GET['section']);
        self::assertStringContainsString('platform.example', $page);
        self::assertStringContainsString('data-orillacart-unlink-assistant="' . $listed[0]['id'] . '"', $page);
        self::assertSame(200, $this->request('DELETE', '/account/assistants/' . $listed[0]['id'], nonce: true)->get_status());
        wp_set_current_user(0);
        self::assertSame(401, $this->ucpRequest('GET', $path, bearer: $fresh['access_token'])->get_status(), 'unlinked, its token is over at once');
        self::assertSame('invalid_grant', $this->raw($this->token(['grant_type' => 'refresh_token', 'client_id' => self::CLIENT, 'refresh_token' => $fresh['refresh_token']]))['error'] ?? null);
    }

    public function testTheBuyerIsAskedOnTheShopsOwnPageLoggedInAndAnswersWithItsNonce(): void
    {
        [, $challenge] = self::pkce();
        /** @var \ArrayObject<int, string> $redirects */
        $redirects = new \ArrayObject();
        // The page would exit after a redirect; the exception brings the test back instead.
        $redirect = static function (string $location) use ($redirects): string {
            $redirects->append($location);

            return $location === '' ? $location : throw new \RuntimeException('redirected');
        };
        $died = static fn(): \Closure => static function (mixed $message, mixed $title = '', mixed $arguments = []): never {
            throw new \DomainException((\is_array($arguments) && \is_int($arguments['response'] ?? null) ? $arguments['response'] : 500) . ' ' . (\is_string($message) ? $message : ''));
        };
        /** @var \ArrayObject<int, string> $fetched */
        $fetched = new \ArrayObject();
        $watch = static function (mixed $pre, array $args, string $url) use ($fetched): mixed {
            $fetched->append($url);

            return $pre;
        };
        add_filter('wp_redirect', $redirect);
        add_filter('wp_die_handler', $died);
        add_filter('pre_http_request', $watch, 9, 3);
        // The page is built when its hook fires; here by hand, with the shop's own services.
        $page = new AgentLinkConsent($this->links(), new WordPressAgentEndpoints());
        $open = function (array $get, array $post = []) use ($page, $redirects): string {
            $redirects->exchangeArray([]);
            [$_GET, $_POST, $_SERVER['REQUEST_METHOD']] = [[WordPressAgentEndpoints::LINK => '1'] + $get, $post, $post === [] ? 'GET' : 'POST'];
            try {
                $page();
            } catch (\RuntimeException) {
                return 'to ' . ($redirects[0] ?? '');
            } catch (\DomainException $shown) {
                return $shown->getMessage();
            } finally {
                [$_GET, $_POST, $_SERVER['REQUEST_METHOD']] = [[], [], 'GET'];
            }

            return 'nothing';
        };
        try {
            self::assertTrue(has_action('template_redirect') !== false);
            $query = self::query($challenge);
            // A visitor logs in first, and comes back to the same request; nothing is fetched for them.
            $login = $open($query + ['unknown' => 'dropped']);
            self::assertStringStartsWith('to ' . wp_login_url(), $login);
            parse_str((string) wp_parse_url(substr($login, 3), \PHP_URL_QUERY), $to);
            parse_str((string) wp_parse_url(\is_string($to['redirect_to'] ?? null) ? $to['redirect_to'] : '', \PHP_URL_QUERY), $kept);
            self::assertSame([WordPressAgentEndpoints::LINK => '1'] + $query, $kept, 'the request the page knows, written anew');
            self::assertCount(0, $fetched);
            self::assertStringStartsWith('403 ', $open($query, $query + ['decision' => 'allow']), 'an answer from nobody is none');

            // The customer is shown who asks, by the host the owner allowed, and what for.
            wp_set_current_user($this->customer);
            $asked = $open($query);
            self::assertStringStartsWith('200 ', $asked);
            self::assertStringContainsString('<strong>platform.example</strong>', $asked);
            self::assertStringContainsString('It calls itself “Shopping Helper”', $asked);
            self::assertStringContainsString('Read the orders you placed at this shop.', $asked);
            self::assertStringContainsString('you go back to: platform.example', $asked);
            self::assertSame(1, preg_match('/name="_wpnonce" value="([a-f0-9]+)"/', $asked, $nonce));
            self::assertStringNotContainsString('Read the orders', $open(['scope' => AgentLinks::CART] + $query), 'only what is asked for');

            // Their answer counts with the page's nonce only.
            self::assertStringStartsWith('403 ', $open($query, $query + ['decision' => 'allow']));
            self::assertStringStartsWith('403 ', $open($query, $query + ['decision' => 'allow', '_wpnonce' => 'abc']));
            self::assertSame([], $this->links()->ofCustomer($this->customer));
            $no = $open($query, $query + ['decision' => 'deny', '_wpnonce' => $nonce[1]]);
            self::assertStringStartsWith('to ' . self::REDIRECT . '?error=access_denied', $no);
            $yes = $open($query, $query + ['decision' => 'allow', '_wpnonce' => $nonce[1]]);
            self::assertStringStartsWith('to ' . self::REDIRECT . '?code=ulc_', $yes);
            parse_str((string) wp_parse_url(substr($yes, 3), \PHP_URL_QUERY), $back);
            self::assertSame(['state-1', $this->links()->issuer()], [$back['state'] ?? null, $back['iss'] ?? null]);

            // A request the platform got wrong goes back to it; one of a platform the owner did not name, or to
            // an address it did not register, stays here and fetches nothing.
            self::assertStringStartsWith('to ' . self::REDIRECT . '?error=invalid_request', $open(['code_challenge_method' => 'plain'] + $query));
            $fetched->exchangeArray([]);
            self::assertStringStartsWith('400 ', $open(['client_id' => 'https://evil.example/client.json'] + $query));
            self::assertCount(0, $fetched, 'a platform the owner did not name is not fetched');
            self::assertStringStartsWith('400 ', $open(['redirect_uri' => 'https://evil.example/callback'] + $query));

            // The shop's staff are not asked at all; and with linking off there is no such page.
            $this->actAs('administrator');
            self::assertStringStartsWith('403 ', $open($query));
            wp_set_current_user($this->customer);
            update_option(OptionAgentLinkSettings::OPTION, '0');
            self::assertStringStartsWith('404 ', $open($query));
            $redirects->exchangeArray([]);
            $_GET = [];
            $page();
            self::assertCount(0, $redirects, 'any other address is not the page\'s: it goes on to the shop');
        } finally {
            remove_filter('wp_redirect', $redirect);
            remove_filter('wp_die_handler', $died);
            remove_filter('pre_http_request', $watch, 9);
            wp_set_current_user(0);
        }
    }

    public function testALinkIsTakenBackByRevokingByAChangedPasswordAndByTheOwner(): void
    {
        $search = fn(string $token): int => $this->ucpRequest('POST', '/ucp/catalog/search', ['query' => 'guide'], bearer: $token)->get_status();
        // Revocation (RFC 7009): either token ends the link; by another client, or of a token that is none, nothing.
        $tokens = $this->linked($this->customer);
        self::assertSame(200, $this->revoke($tokens['refresh_token'], 'https://platform.example/other.json')->get_status());
        self::assertSame(200, $this->revoke('nonsense')->get_status());
        self::assertSame(200, $search($tokens['access_token']));
        self::assertSame(200, $this->revoke($tokens['refresh_token'])->get_status());
        self::assertSame(401, $search($tokens['access_token']), 'the refresh token revoked ends its access token at once');

        // A code that comes back was seen by someone else: the link it made ends.
        [$verifier, $challenge] = self::pkce();
        parse_str((string) wp_parse_url($this->links()->approve($this->links()->authorization(self::query($challenge)), $this->customer), \PHP_URL_QUERY), $back);
        $exchange = ['grant_type' => 'authorization_code', 'client_id' => self::CLIENT, 'redirect_uri' => self::REDIRECT, 'code' => $back['code'] ?? '', 'code_verifier' => $verifier];
        $tokens = $this->raw($this->token($exchange));
        self::assertIsString($tokens['access_token'] ?? null);
        self::assertSame(200, $search($tokens['access_token']));
        self::assertSame('invalid_grant', $this->raw($this->token($exchange))['error'] ?? null);
        self::assertSame(401, $search($tokens['access_token']));

        // A changed password ends every link of the account, and the codes not used yet (PLAN 1331).
        $tokens = $this->linked($this->customer);
        [$verifier, $challenge] = self::pkce();
        parse_str((string) wp_parse_url($this->links()->approve($this->links()->authorization(self::query($challenge)), $this->customer), \PHP_URL_QUERY), $back);
        $unused = ['grant_type' => 'authorization_code', 'client_id' => self::CLIENT, 'redirect_uri' => self::REDIRECT, 'code' => $back['code'] ?? '', 'code_verifier' => $verifier];
        wp_update_user(['ID' => $this->customer, 'display_name' => 'Ada L.']);
        self::assertSame(200, $search($tokens['access_token']), 'another change of the profile does not');
        wp_update_user(['ID' => $this->customer, 'user_pass' => wp_generate_password()]);
        self::assertSame(401, $search($tokens['access_token']));
        self::assertSame('invalid_grant', $this->raw($this->token($unused))['error'] ?? null);
        // What is given in the second the links ended is over with them: the links below are made after it.
        sleep(1);

        // The shop's staff cannot be linked: the answer is the buyer's no.
        $admin = $this->actAs('administrator');
        wp_set_current_user(0);
        [, $challenge] = self::pkce();
        parse_str((string) wp_parse_url($this->links()->approve($this->links()->authorization(self::query($challenge)), $admin), \PHP_URL_QUERY), $denied);
        self::assertSame('access_denied', $denied['error'] ?? null);

        // A scope the shop does not give is said to the platform; a platform the owner did not name, or an
        // address it did not register, is not sent anything.
        $error = fn(array $query): OAuthError => $this->refusedWith($query);
        self::assertSame(['invalid_scope', true], [$error(['scope' => 'dev.ucp.shopping.order:manage'] + self::query($challenge))->error, $error(['scope' => 'shop:write'] + self::query($challenge))->redirectable]);
        self::assertSame(['invalid_request', true], [$error(['code_challenge_method' => 'plain'] + self::query($challenge))->error, $error(['code_challenge_method' => 'plain'] + self::query($challenge))->redirectable]);
        self::assertSame(['invalid_request', false], [$error(['redirect_uri' => 'https://evil.example/callback'] + self::query($challenge))->error, $error(['redirect_uri' => 'https://evil.example/callback'] + self::query($challenge))->redirectable]);
        self::assertSame(['invalid_client', false], [$error(['client_id' => 'https://evil.example/client.json'] + self::query($challenge))->error, $error(['client_id' => 'ocl_' . str_repeat('a', 32)] + self::query($challenge))->redirectable]);

        // The owner takes the platform off the list: its links are gone, and it may not ask again.
        $tokens = $this->linked($this->customer);
        $this->actAs('administrator');
        self::assertSame(422, $this->request('PUT', '/agent-commerce', ['link_platforms' => ['not a host']], nonce: true)->get_status());
        $saved = $this->data($this->request('PUT', '/agent-commerce', ['link_platforms' => ['https://Other.example/anything']], nonce: true));
        self::assertSame([true, ['other.example'], true], [$saved['linking'] ?? null, $saved['link_platforms'] ?? null, $saved['linking_available'] ?? null]);
        wp_set_current_user(0);
        self::assertSame(401, $search($tokens['access_token']));
        self::assertSame([], $this->links()->ofCustomer($this->customer));
        self::assertSame('invalid_client', $error(self::query($challenge))->error);
        self::assertSame(401, $this->token(['grant_type' => 'refresh_token', 'client_id' => self::CLIENT, 'refresh_token' => $tokens['refresh_token']])->get_status());

        // Switched off, the shop says nothing of linking and gives nothing.
        update_option(OptionAgentLinkSettings::PLATFORMS, ['platform.example']);
        $tokens = $this->linked($this->customer);
        update_option(OptionAgentLinkSettings::OPTION, '0');
        self::assertSame(401, $search($tokens['access_token']));
        self::assertSame(404, $this->request('GET', '/ucp/oauth/.well-known/oauth-authorization-server')->get_status());
        self::assertArrayNotHasKey(AgentLinks::CAPABILITY, self::list(self::at(json_decode((string) wp_json_encode($this->ucp()->profile()), true), 'ucp', 'capabilities')));
        self::assertSame(503, $this->token(['grant_type' => 'refresh_token', 'client_id' => self::CLIENT, 'refresh_token' => $tokens['refresh_token']])->get_status());
    }

    /**
     * Links the customer's account as the buyer's yes and the platform's exchange do.
     *
     * @return array{access_token: string, refresh_token: string, token_type: mixed, expires_in: mixed, scope: mixed}
     */
    private function linked(int $customer, string $scope = ''): array
    {
        [$verifier, $challenge] = self::pkce();
        $links = $this->links();
        parse_str((string) wp_parse_url($links->approve($links->authorization(($scope === '' ? [] : ['scope' => $scope]) + self::query($challenge)), $customer), \PHP_URL_QUERY), $back);
        $answer = $this->token(['grant_type' => 'authorization_code', 'client_id' => self::CLIENT, 'redirect_uri' => self::REDIRECT, 'code' => $back['code'] ?? '', 'code_verifier' => $verifier]);
        $tokens = $this->raw($answer);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($tokens));
        self::assertSame('no-store', $answer->get_headers()['Cache-Control'] ?? null);
        $access = $tokens['access_token'] ?? null;
        $refresh = $tokens['refresh_token'] ?? null;
        self::assertIsString($access);
        self::assertIsString($refresh);
        self::assertMatchesRegularExpression('/^ual_[a-f0-9]{48}$/', $access);

        return ['access_token' => $access, 'refresh_token' => $refresh, 'token_type' => $tokens['token_type'] ?? null, 'expires_in' => $tokens['expires_in'] ?? null, 'scope' => $tokens['scope'] ?? null];
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function refusedWith(array $query): OAuthError
    {
        try {
            $this->links()->authorization($query);
        } catch (OAuthError $e) {
            return $e;
        }
        self::fail('The request was taken.');
    }

    private function newCustomer(string $name): int
    {
        $id = wp_insert_user(['user_login' => $name . '_' . uniqid(), 'user_email' => $name . '.' . uniqid() . '@example.com', 'user_pass' => wp_generate_password(), 'first_name' => ucfirst($name), 'role' => WordPressAccounts::ROLE]);
        self::assertIsInt($id);
        $this->users[] = $id;

        return $id;
    }

    /** What the answer's WWW-Authenticate says. */
    private static function challenge(\WP_REST_Response $response): string
    {
        $header = $response->get_headers()['WWW-Authenticate'] ?? null;

        return \is_string($header) ? $header : '';
    }

    /** @return array{string, string} the verifier and its challenge */
    private static function pkce(): array
    {
        $verifier = bin2hex(random_bytes(32));

        return [$verifier, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
    }

    /**
     * @return array<string, string>
     */
    private static function query(string $challenge): array
    {
        return ['response_type' => 'code', 'client_id' => self::CLIENT, 'redirect_uri' => self::REDIRECT, 'state' => 'state-1', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256'];
    }

    /**
     * @param array<string, mixed> $form
     */
    private function token(array $form): \WP_REST_Response
    {
        $request = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/oauth/token');
        $request->set_header('Content-Type', 'application/x-www-form-urlencoded');
        $request->set_body_params($form);

        return rest_do_request($request);
    }

    private function revoke(string $token, string $client = self::CLIENT): \WP_REST_Response
    {
        $request = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/oauth/revoke');
        $request->set_header('Content-Type', 'application/x-www-form-urlencoded');
        $request->set_body_params(['token' => $token, 'client_id' => $client]);

        return rest_do_request($request);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function ucpRequest(string $method, string $route, array $body = [], ?string $key = null, ?string $bearer = null): \WP_REST_Response
    {
        $request = new \WP_REST_Request($method, self::NAMESPACE . $route);
        $request->set_header('UCP-Agent', 'profile="' . self::AGENT . '"');
        if ($key !== null) {
            $request->set_header('Idempotency-Key', $key);
        }
        if ($bearer !== null) {
            $request->set_header('Authorization', 'Bearer ' . $bearer);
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
     * @return array<string, mixed>
     */
    private function body(\WP_REST_Response $response): array
    {
        self::assertContains($response->get_status(), [200, 201], (string) wp_json_encode($response->get_data()));

        return $this->raw($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function raw(\WP_REST_Response $response): array
    {
        $data = json_decode((string) wp_json_encode($response->get_data()), true);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param array<string, mixed> $session
     */
    private static function total(array $session): mixed
    {
        return array_column(self::list($session['totals'] ?? null), 'amount', 'type')['total'] ?? null;
    }

    private static function at(mixed $value, int|string ...$path): mixed
    {
        foreach ($path as $step) {
            $value = \is_array($value) ? ($value[$step] ?? null) : null;
        }

        return $value;
    }

    /**
     * @return array<mixed>
     */
    private static function list(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    private function db(): \wpdb
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);

        return $wpdb;
    }

    private function links(): AgentLinks
    {
        $links = self::kernel()->container()->get(AgentLinks::class);
        self::assertInstanceOf(AgentLinks::class, $links);

        return $links;
    }

    private function ucp(): UcpService
    {
        $ucp = self::kernel()->container()->get(UcpService::class);
        self::assertInstanceOf(UcpService::class, $ucp);

        return $ucp;
    }
}

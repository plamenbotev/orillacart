<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\AgentOrderUpdates;
use OrillaCart\Agents\Application\ShopSigningKeys;
use OrillaCart\Agents\Application\TellAgentOfOrder;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentCommerceSwitch;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentErrors;
use OrillaCart\Agents\Infrastructure\WordPress\OptionAgentLinkSettings;
use OrillaCart\Cart\Application\AbandonedCarts;
use OrillaCart\Cart\Application\CartPlacing;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Inventory\Application\StockService;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Payment\Application\Payments;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Http\Signatures\MessageSignatures;
use OrillaCart\Shared\Http\Signatures\PublicJwk;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use OrillaCart\Tests\Fixtures\Agents\SigningAgent;

/**
 * PLAN 737: races tested as races. Each test sends several requests at the same moment, every one a process with
 * its own database connection (AtOnce), and asserts what must hold however they fall: one cart is one order, a
 * piece of stock is sold once, a cart is claimed once, a reminder is sent once, a shopper's waiting orders stay
 * within the shop's limit, an order has one open payment, and an agent's key runs its change once.
 */
final class SimultaneousRequestsTest extends RestTestCase
{
    private const string AGENT = 'https://agent.example/profile.json';
    private const string OTHER_AGENT = 'https://other-agent.example/profile.json';
    /** Where the agent's profile says it takes order updates: a name that leads nowhere, should a message ever leave the test. */
    private const string AGENT_HEARS_AT = 'https://agent.example/webhooks/orders?shop=7';

    /** @var list<int> */
    private array $posts = [];
    private int $product;
    private int $stockroom;
    private int $rate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        unset($_COOKIE[CartCookie::NAME]);
        $this->actAs('administrator');
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Lamp', 'post_status' => 'publish']);
        self::assertIsInt($post);
        $this->posts[] = $post;
        $this->product = $post;
        self::assertSame(200, $this->request('PUT', "/products/{$post}", ['price' => '33.33', 'weight' => '2.5'], nonce: true)->get_status());
        $this->stockroom = $this->id($this->request('POST', '/stockrooms', ['name' => 'Sofia'], nonce: true));
        $this->setStock('product', $this->product, [$this->stockroom => 3]);
        $rates = $this->data($this->request('POST', '/carriers', ['name' => 'Courier', 'rates' => [['name' => 'Bulgaria', 'price' => '5', 'regions' => ['BG'], 'weight' => ['min' => '0', 'max' => '20']]]], nonce: true))['rates'] ?? null;
        self::assertIsArray($rates);
        self::assertIsArray($rates[0]);
        self::assertIsInt($rates[0]['id']);
        $this->rate = $rates[0]['id'];
        foreach ([
            'cash_on_delivery' => ['name' => 'Cash on delivery', 'active' => true, 'countries' => ['BG']],
            'bank_transfer' => ['name' => 'Bank transfer', 'active' => true, 'position' => 2],
            'paypal' => ['name' => 'PayPal', 'active' => true, 'position' => 3, 'settings' => ['client_id' => 'client', 'client_secret' => 'S3cr3t-value', 'sandbox' => true, 'webhook_id' => 'WH-1']],
        ] as $gateway => $method) {
            $saved = $this->request('PUT', "/payment-methods/{$gateway}", $method, nonce: true);
            self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        }
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[CartCookie::NAME]);
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        $this->posts = [];
        $this->clean();
        parent::tearDown();
    }

    public function testACartSentThreeTimesAtOnceIsOneOrder(): void
    {
        $cart = $this->cart();
        $order = AtOnce::request('POST', '/checkout', $this->order('cash_on_delivery'), cart: $cart);

        $answers = AtOnce::together($order, $order, $order);

        self::assertSame([201], $this->statuses($answers, 201), $this->told($answers));
        self::assertSame([], $this->statuses($answers, 0, 500), 'the others are refused, not broken: ' . $this->told($answers));
        self::assertSame('1', $this->rows('orders'));
        self::assertSame(2, $this->available(), 'its piece was taken once');
    }

    /**
     * PLAN 1071: a delivery slot that takes one order a day. Before, each order counted the slot's orders before it
     * was placed, so two placed at once both found it free and both took it.
     */
    public function testTheLastPlaceInADeliverySlotIsTakenOnce(): void
    {
        $this->actAs('administrator');
        $made = $this->request('POST', '/carriers', ['name' => 'Evening courier', 'rates' => [['name' => 'Bulgaria', 'price' => '7', 'regions' => ['BG'], 'weight' => ['min' => '0', 'max' => '20']]], 'delivery_schedule' => [
            'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'lead_days' => 1, 'days_ahead' => 7, 'required' => true,
            'slots' => [['id' => 'evening', 'from' => '17:00', 'to' => '20:00', 'limit' => 1]],
        ]], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $rates = $this->data($made)['rates'] ?? null;
        self::assertIsArray($rates);
        self::assertIsArray($rates[0]);
        self::assertIsInt($rates[0]['id']);
        wp_set_current_user(0);
        $day = wp_date('Y-m-d', time() + 2 * 86_400);
        $orders = [];
        foreach (['ada', 'grace'] as $shopper) {
            $orders[] = AtOnce::request('POST', '/checkout', ['shipping_option' => 'rate:' . $rates[0]['id'], 'delivery_date' => $day, 'delivery_slot' => 'evening'] + $this->order('cash_on_delivery', "{$shopper}@example.com"), cart: $this->cart());
        }

        $answers = AtOnce::together(...$orders);

        self::assertCount(1, $this->statuses($answers, 201), $this->told($answers));
        $refused = array_values(array_filter($answers, static fn(array $answer): bool => $answer['status'] !== 201));
        self::assertSame(['orillacart_delivery_slot_full'], array_map(static fn(array $answer): mixed => \is_array($answer['data']) ? ($answer['data']['code'] ?? null) : null, $refused), $this->told($answers));
        self::assertSame('1', $this->rows('orders'));
        $wpdb = $this->db();
        self::assertSame('1', $wpdb->get_var((string) $wpdb->prepare('SELECT booked FROM %i WHERE day = %s', $wpdb->prefix . 'orillacart_delivery_bookings', $day)), 'one place taken');
    }

    public function testTheLastPiecesAreSoldOnceEach(): void
    {
        // Three lamps, five shoppers who each want one.
        $orders = [];
        foreach (range(1, 5) as $shopper) {
            $orders[] = AtOnce::request('POST', '/checkout', $this->order('cash_on_delivery', "shopper{$shopper}@example.com"), cart: $this->cart());
        }

        $answers = AtOnce::together(...$orders);

        self::assertCount(3, $this->statuses($answers, 201), $this->told($answers));
        $refused = array_values(array_filter($answers, static fn(array $answer): bool => $answer['status'] !== 201));
        self::assertSame(['orillacart_out_of_stock', 'orillacart_out_of_stock'], array_map(static fn(array $answer): mixed => \is_array($answer['data']) ? ($answer['data']['code'] ?? null) : null, $refused), $this->told($answers));
        self::assertSame(0, $this->available(), 'none sold twice, none left');
        self::assertSame('3', $this->rows('orders'));
    }

    /** PLAN 1070: the last piece, two shoppers at once: one buys it, the other is told it is gone. */
    public function testTheLastPieceIsSoldToOneOfTwoShoppersAtOnce(): void
    {
        $this->actAs('administrator');
        $this->setStock('product', $this->product, [$this->stockroom => 1]);
        wp_set_current_user(0);
        $orders = [];
        foreach (['ada', 'grace'] as $shopper) {
            $orders[] = AtOnce::request('POST', '/checkout', $this->order('cash_on_delivery', "{$shopper}@example.com"), cart: $this->cart());
        }

        $answers = AtOnce::together(...$orders);

        self::assertCount(1, $this->statuses($answers, 201), $this->told($answers));
        $refused = array_values(array_filter($answers, static fn(array $answer): bool => $answer['status'] !== 201));
        self::assertSame(['orillacart_out_of_stock'], array_map(static fn(array $answer): mixed => \is_array($answer['data']) ? ($answer['data']['code'] ?? null) : null, $refused), $this->told($answers));
        self::assertSame(0, $this->available());
        self::assertSame('1', $this->rows('orders'));
    }

    /**
     * PLAN 1070: three staff change one order at once, two its customer's details, one adds a note. Each change is
     * made on the order as the ones before it left it, or refused as changed meanwhile: none is saved from a copy
     * older than another's change. Before, the order was read, then locked: the lock waited for the others, but
     * MySQL had fixed what the transaction reads at that first read, so the order's notes and lines, loaded after the
     * wait, were the ones from before it, and a change could be made from them.
     */
    public function testStaffChangingOneOrderAtOnceEachChangeTheOrderAsTheOthersLeftIt(): void
    {
        $_COOKIE[CartCookie::NAME] = $this->cart();
        $placed = $this->request('POST', '/checkout', $this->order('bank_transfer'), nonce: true);
        unset($_COOKIE[CartCookie::NAME]);
        self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
        $order = $this->data($placed)['number'] ?? null;
        self::assertIsInt($order);
        $wpdb = $this->db();
        $version = (int) $wpdb->get_var((string) $wpdb->prepare('SELECT version FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_orders', $order));
        $notes = (int) $wpdb->get_var((string) $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE order_id = %d', $wpdb->prefix . 'orillacart_order_notes', $order));
        $admin = $this->actAs('administrator');
        wp_set_current_user(0);
        $address = $this->order('bank_transfer')['billing'];
        $contact = static fn(string $email): array => AtOnce::request('PUT', "/orders/{$order}/contact", ['email' => $email, 'billing' => $address, 'shipping_address' => $address], user: $admin);

        $answers = AtOnce::together($contact('first@example.com'), $contact('second@example.com'), AtOnce::request('POST', "/orders/{$order}/notes", ['text' => 'Called the customer.'], user: $admin));

        $told = $this->told($answers);
        self::assertSame([], array_values(array_diff(array_column($answers, 'status'), [200, 201, 409])), 'each is saved, or refused as changed meanwhile: ' . $told);
        $seen = [];
        foreach ($answers as $answer) {
            self::assertIsArray($answer['data'], $told);
            if ($answer['status'] === 409) {
                self::assertSame('orillacart_changed_meanwhile', $answer['data']['code'] ?? null, $told);

                continue;
            }
            self::assertIsArray($answer['data']['notes'] ?? null, $told);
            $seen[] = array_map(static fn(mixed $note): string => \is_array($note) && \is_int($note['id'] ?? null) ? (string) $note['id'] : '', $answer['data']['notes']);
        }
        self::assertNotSame([], $seen, $told);
        usort($seen, static fn(array $one, array $other): int => \count($one) <=> \count($other));
        foreach (\array_slice($seen, 1) as $at => $later) {
            self::assertSame([], array_values(array_diff($seen[$at], $later)), 'each change saw the notes of those saved before it: ' . $told);
        }
        self::assertSame($notes + \count($seen), (int) $wpdb->get_var((string) $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE order_id = %d', $wpdb->prefix . 'orillacart_order_notes', $order)), 'every saved change left its note');
        $contacts = \count($this->statuses($answers, 200));
        self::assertSame($version + $contacts, (int) $wpdb->get_var((string) $wpdb->prepare('SELECT version FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_orders', $order)), 'each saved change of the details moved the version once (a note is a row of its own)');
    }

    public function testAVisitorsCartIsClaimedOnceWhenItsCustomerSignsInTwiceAtOnce(): void
    {
        $cart = $this->cart();
        $customer = $this->actAs('subscriber');
        wp_set_current_user(0);
        $claim = AtOnce::claim($cart, $customer);

        $answers = AtOnce::together($claim, $claim, $claim);

        self::assertSame([200, 200, 200], array_column($answers, 'status'), $this->told($answers));
        $tokens = array_values(array_filter(array_column($answers, 'data'), \is_string(...)));
        self::assertCount(1, $tokens, 'one sign-in took it: ' . $this->told($answers));
        self::assertNotSame($cart, $tokens[0], 'under a new token');
        $wpdb = $this->db();
        self::assertSame([(string) $customer], $wpdb->get_col("SELECT customer_id FROM {$wpdb->prefix}orillacart_carts"), 'one cart, the customer\'s');
        self::assertSame(['1'], $wpdb->get_col("SELECT quantity FROM {$wpdb->prefix}orillacart_cart_lines"), 'with its lamp once');
    }

    public function testAReminderThreeWorkersTakeAtOnceIsSentOnce(): void
    {
        $cart = $this->cart();
        $_COOKIE[CartCookie::NAME] = $cart;
        self::assertSame(204, $this->request('POST', '/cart/checkout-contact', ['email' => 'ada@example.com', 'remind' => true], nonce: true)->get_status());
        unset($_COOKIE[CartCookie::NAME]);
        $abandoned = self::kernel()->container()->get(AbandonedCarts::class);
        self::assertInstanceOf(AbandonedCarts::class, $abandoned);
        $left = $abandoned->mark(new \DateTimeImmutable('+5 hours'));
        self::assertCount(1, $left);
        $remind = AtOnce::remind($left[0]);

        $answers = AtOnce::together($remind, $remind, $remind);

        self::assertSame([200, 200, 200], array_column($answers, 'status'), $this->told($answers));
        self::assertSame(['ada@example.com'], array_merge(...array_column($answers, 'mails')), 'one worker sent it');
    }

    public function testAShoppersOrdersSentAtOnceStayWithinTheUnpaidLimit(): void
    {
        $settings = self::kernel()->container()->get(SettingsService::class);
        self::assertInstanceOf(SettingsService::class, $settings);
        $most = $settings->current()->unpaidOrdersEach;
        self::assertIsInt($most, 'the shop limits the orders that wait for a transfer');
        $this->actAs('administrator');
        $this->setStock('product', $this->product, [$this->stockroom => $most + 5]);
        wp_set_current_user(0);
        // One guest, by where the orders come from, with two carts more than may wait.
        $orders = [];
        for ($n = 0; $n < $most + 2; ++$n) {
            $orders[] = AtOnce::request('POST', '/checkout', $this->order('bank_transfer'), cart: $this->cart());
        }

        $answers = AtOnce::together(...$orders);

        self::assertCount($most, $this->statuses($answers, 201), $this->told($answers));
        self::assertSame([], $this->statuses($answers, 0, 500), $this->told($answers));
        self::assertSame((string) $most, $this->rows('orders'));
        self::assertSame(5, $this->available(), 'and hold no more stock than that');
    }

    public function testPayNowPressedTwiceAtOnceLeavesTheOrderOneOpenPayment(): void
    {
        $_COOKIE[CartCookie::NAME] = $this->cart();
        $placed = $this->request('POST', '/checkout', $this->order('bank_transfer'), nonce: true);
        unset($_COOKIE[CartCookie::NAME]);
        self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
        $url = $this->data($placed)['receipt_url'] ?? null;
        self::assertIsString($url);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertIsString($query['orillacart_order'] ?? null);
        $pay = AtOnce::request('POST', "/receipts/{$query['orillacart_order']}/payment", ['payment' => 'paypal'], paypal: true);

        $answers = AtOnce::together($pay, $pay);

        self::assertNotSame([], $this->statuses($answers, 200), $this->told($answers));
        self::assertSame([], $this->statuses($answers, 0, 500), $this->told($answers));
        $wpdb = $this->db();
        self::assertSame('1', $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_payments WHERE gateway = 'paypal' AND status = 'pending'"), 'one PayPal payment the customer may still finish: ' . $this->told($answers));
    }

    /**
     * PLAN 1014, what the test above caught now and then: the second press read the order's payments before it
     * waited for the first, and after the wait was handed the same copies, the first's payment still without the
     * reference PayPal had given it since, so it was left open. Whatever asks for an order's payments reads the rows.
     */
    public function testAnOrdersPaymentsAreReadAsTheyAreNow(): void
    {
        $_COOKIE[CartCookie::NAME] = $this->cart();
        $placed = $this->request('POST', '/checkout', $this->order('bank_transfer'), nonce: true);
        unset($_COOKIE[CartCookie::NAME]);
        $number = $this->data($placed)['number'] ?? null;
        self::assertIsInt($number);
        $payments = self::kernel()->container()->get(Payments::class);
        self::assertInstanceOf(Payments::class, $payments);
        self::assertFalse($payments->isHeld($number), 'nothing of it may have been paid');

        // Another request hears from the provider meanwhile that the money may have been taken.
        $wpdb = $this->db();
        self::assertSame(1, $wpdb->query((string) $wpdb->prepare('UPDATE %i SET transaction_id = %s WHERE order_id = %d', $wpdb->prefix . 'orillacart_payments', 'TX-SINCE', $number)));

        self::assertTrue($payments->isHeld($number));
    }

    public function testAnAgentsKeySentThreeTimesAtOnceMakesOneSession(): void
    {
        $wasOn = get_option(OptionAgentCommerceSwitch::OPTION);
        update_option(OptionAgentCommerceSwitch::OPTION, '1');
        $profile = self::agentsProfile();
        add_filter('pre_http_request', $profile, 10, 3);
        try {
            delete_transient('orillacart_ucp_agent_' . md5(self::AGENT));
            $body = ['line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]]];
            $headers = ['UCP-Agent' => 'profile="' . self::AGENT . '"', 'Request-Id' => 'req-' . uniqid()];
            $first = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/checkout-sessions');
            foreach ($headers + ['Idempotency-Key' => 'key-' . uniqid(), 'Content-Type' => 'application/json'] as $name => $value) {
                $first->set_header($name, $value);
            }
            $first->set_body((string) wp_json_encode($body));
            $made = rest_do_request($first);
            self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
            self::assertSame('1', $this->rows('agent_checkouts'));
            $create = AtOnce::request('POST', '/ucp/checkout-sessions', $body, headers: $headers + ['Idempotency-Key' => 'key-' . uniqid()], nonce: false);

            $answers = AtOnce::together($create, $create, $create);

            self::assertNotSame([], $this->statuses($answers, 201), $this->told($answers));
            self::assertSame([], $this->statuses($answers, 0, 500), $this->told($answers));
            self::assertSame('2', $this->rows('agent_checkouts'), 'the key made one session: ' . $this->told($answers));
            // PLAN 676: a cart asked to become a checkout three times at once becomes one, counted once.
            $cart = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/carts');
            foreach ($headers + ['Idempotency-Key' => 'key-' . uniqid(), 'Content-Type' => 'application/json'] as $name => $value) {
                $cart->set_header($name, $value);
            }
            $cart->set_body((string) wp_json_encode($body));
            $cartId = self::at(json_decode((string) wp_json_encode(rest_do_request($cart)->get_data()), true), 'id');
            self::assertIsString($cartId);
            $convert = static fn(): array => AtOnce::request('POST', '/ucp/checkout-sessions', ['cart_id' => $cartId], headers: $headers + ['Idempotency-Key' => 'key-' . uniqid()], nonce: false);
            $converted = AtOnce::together($convert(), $convert(), $convert());
            self::assertCount(3, $this->statuses($converted, 201), $this->told($converted));
            self::assertSame('3', $this->rows('agent_checkouts'));
            self::assertSame('3', $this->db()->get_var("SELECT SUM(started) FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'"), 'the two before and this one');
            $this->db()->query("UPDATE {$this->db()->prefix}orillacart_agent_activity SET started = started - 1 WHERE platform = 'agent.example'");

            // PLAN 695: counted as the two it made.
            self::assertSame('2', $this->db()->get_var("SELECT SUM(started) FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'"));
        } finally {
            remove_filter('pre_http_request', $profile, 10);
            $this->db()->query("DELETE FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'");
            delete_option(OptionAgentErrors::OPTION);
            $wasOn === false ? delete_option(OptionAgentCommerceSwitch::OPTION) : update_option(OptionAgentCommerceSwitch::OPTION, $wasOn);
        }
    }

    /** A visitor's cart with one lamp: its cookie. */
    private function cart(): string
    {
        unset($_COOKIE[CartCookie::NAME]);
        $added = $this->request('POST', '/cart/items', ['product_id' => $this->product, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $header = $added->get_headers()['Set-Cookie'] ?? '';
        self::assertIsString($header);
        self::assertSame(1, preg_match('/^' . CartCookie::NAME . '=([a-f0-9]{64});/', $header, $found));

        return $found[1];
    }

    /**
     * PLAN 669: the order a buyer places from the cart an agent prepared says which platform prepared it, once,
     * however often Place order is pressed: in the list, its filter, the order and Home's count of the week.
     */
    public function testAnAgentsCartOrderedTwiceAtOnceIsOneOrderThatSaysWhereItCameFrom(): void
    {
        $wasOn = get_option(OptionAgentCommerceSwitch::OPTION);
        update_option(OptionAgentCommerceSwitch::OPTION, '1');
        $agent = new SigningAgent();
        $stranger = new SigningAgent('another-platform');
        /** @var \ArrayObject<int, array{headers: array<mixed>, body: string}> $told */
        $told = new \ArrayObject();
        $profile = self::agentsProfile([self::AGENT => [$agent->jwk()], self::OTHER_AGENT => [$stranger->jwk()]], $told);
        add_filter('pre_http_request', $profile, 10, 3);
        $address = $_SERVER['REQUEST_URI'] ?? null;
        try {
            delete_transient('orillacart_ucp_agent_' . md5(self::AGENT));
            delete_transient('orillacart_ucp_agent_' . md5(self::OTHER_AGENT));
            delete_option(OptionAgentErrors::OPTION);
            $create = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/checkout-sessions');
            foreach (['UCP-Agent' => 'profile="' . self::AGENT . '"', 'Request-Id' => 'req-' . uniqid(), 'Idempotency-Key' => 'key-' . uniqid(), 'Content-Type' => 'application/json'] as $name => $value) {
                $create->set_header($name, $value);
            }
            $create->set_body((string) wp_json_encode([
                'line_items' => [['item' => ['id' => 'prod_' . $this->product], 'quantity' => 1]],
                // PLAN 668: where the buyer is, before an address is known. PLAN 1016: what the agent says brought them.
                'context' => ['address_country' => 'bg', 'postal_code' => '1000'],
                'attribution' => ['campaign_id' => 'spring', 'gclid' => 'abc-123', 'count' => 5, 'a name' => 'x', 'note' => '<b>bold</b>'],
            ]));
            $session = json_decode((string) wp_json_encode(rest_do_request($create)->get_data()), true);
            self::assertIsArray($session);
            self::assertIsString($session['id'] ?? null, (string) wp_json_encode($session));
            self::assertStringContainsString('"rate:' . $this->rate . '"', (string) wp_json_encode($session['fulfillment'] ?? null), 'the ways to ship to the country said, before an address');
            $checkouts = self::kernel()->container()->get(AgentCheckouts::class);
            \assert($checkouts instanceof AgentCheckouts);
            $cart = $checkouts->handover($this->handoverOf($session['id']));
            self::assertIsString($cart);
            $order = AtOnce::request('POST', '/checkout', $this->order('cash_on_delivery'), cart: $cart);

            $answers = AtOnce::together($order, $order);

            self::assertSame([201], $this->statuses($answers, 201), $this->told($answers));
            self::assertSame(['agent:agent.example'], $this->db()->get_col("SELECT source FROM {$this->db()->prefix}orillacart_orders"));
            self::assertSame(['The agent says what brought the buyer: campaign_id=spring, gclid=abc-123.'], $this->db()->get_col("SELECT text FROM {$this->db()->prefix}orillacart_order_notes WHERE text LIKE 'The agent says%'"), 'once, and only what is written as a link\'s parameters are');
            // Another shopper's order, of the shop's own pages.
            self::assertSame([201], $this->statuses(AtOnce::together(AtOnce::request('POST', '/checkout', $this->order('cash_on_delivery', 'bo@example.com'), cart: $this->cart())), 201));

            $this->actAs('administrator');
            $found = $this->data($this->request('GET', '/orders?source=agent'));
            self::assertSame(1, $found['total'] ?? null);
            $orders = $found['orders'] ?? null;
            self::assertIsArray($orders);
            $first = $orders[0] ?? null;
            self::assertIsArray($first);
            self::assertSame('agent:agent.example', $first['source'] ?? null);
            self::assertIsInt($first['number'] ?? null);
            self::assertSame(1, $this->data($this->request('GET', '/orders?source=agent:agent.example'))['total'] ?? null);
            self::assertSame(0, $this->data($this->request('GET', '/orders?source=agent:other.example'))['total'] ?? null);
            self::assertSame(2, $this->data($this->request('GET', '/orders'))['total'] ?? null);
            self::assertSame(422, $this->request('GET', '/orders?source=' . rawurlencode('agent:%'))->get_status(), 'a source is written as one');
            $sources = $this->data($this->request('GET', '/orders/facets'))['sources'] ?? null;
            self::assertIsArray($sources);
            self::assertContains('agent:agent.example', $sources);
            self::assertSame('agent:agent.example', $this->data($this->request('GET', '/orders/' . $first['number']))['source'] ?? null);
            foreach (array_keys(wp_load_alloptions()) as $option) {
                if (str_starts_with((string) $option, '_transient_orillacart_home_')) {
                    delete_transient(substr((string) $option, \strlen('_transient_')));
                }
            }
            $week = $this->data($this->request('GET', '/home'))['week'] ?? null;
            self::assertIsArray($week);
            self::assertSame(1, $week['from_agents'] ?? null, 'of the two orders placed');

            // PLAN 695: the owner sees what the platform's agents did: one session started and, though two
            // requests placed its order at once, one completed.
            $counts = $this->db()->get_row((string) $this->db()->prepare('SELECT SUM(started) AS started, SUM(handed) AS handed, SUM(completed) AS completed FROM %i WHERE platform = %s', $this->db()->prefix . 'orillacart_agent_activity', 'agent.example'), ARRAY_A);
            self::assertSame(['started' => '1', 'handed' => '0', 'completed' => '1'], $counts);

            // PLAN 696: the reports count it as the agent's.
            $runner = self::kernel()->container()->get(JobRunner::class);
            self::assertInstanceOf(JobRunner::class, $runner);
            while ($runner->work(['reports'], 50, 'test')->count() > 0);
            self::assertSame('agent:agent.example', $this->db()->get_var((string) $this->db()->prepare('SELECT source FROM %i WHERE order_id = %d', $this->db()->prefix . 'orillacart_report_orders', $first['number'])));

            // PLAN 683: the agent reads the order its session placed, with a signed request, and no other does.
            $number = $first['number'];
            $others = array_values(array_diff(array_map(intval(...), $this->db()->get_col("SELECT id FROM {$this->db()->prefix}orillacart_orders")), [$number]));
            self::assertCount(1, $others);
            wp_set_current_user(0);
            $read = fn(SigningAgent $as, string $who, int $order, bool $signed = true): \WP_REST_Response => $this->orderAsAgent($as, $who, $order, $signed);
            $unsigned = $read($agent, self::AGENT, $number, false);
            self::assertSame([401, 'signature_missing'], [$unsigned->get_status(), self::code($unsigned)]);
            self::assertSame(404, $read($stranger, self::OTHER_AGENT, $number)->get_status(), 'another platform, signing as itself');
            self::assertSame(401, $read($stranger, self::AGENT, $number)->get_status(), 'another\'s key under the agent\'s name');
            self::assertSame(404, $read($agent, self::AGENT, $others[0])->get_status(), 'an order no session of its placed');
            $answer = $read($agent, self::AGENT, $number);
            self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
            $order = json_decode((string) wp_json_encode($answer->get_data()), true);
            self::assertIsArray($order);
            self::assertSame([(string) $number, $session['id'], 'EUR'], [$order['id'] ?? null, $order['checkout_id'] ?? null, $order['currency'] ?? null]);
            self::assertSame(['original' => 1, 'total' => 1, 'fulfilled' => 0], self::at($order, 'line_items', 0, 'quantity'));
            self::assertSame(['processing', 'prod_' . $this->product, 3333], [self::at($order, 'line_items', 0, 'status'), self::at($order, 'line_items', 0, 'item', 'id'), self::at($order, 'line_items', 0, 'item', 'price')]);
            self::assertSame(3833, array_column(array_filter(\is_array($order['totals'] ?? null) ? $order['totals'] : [], is_array(...)), 'amount', 'type')['total'] ?? null);
            self::assertSame(['shipping', ['address_locality' => 'Sofia', 'postal_code' => '1000', 'address_country' => 'BG']], [self::at($order, 'fulfillment', 'expectations', 0, 'method_type'), self::at($order, 'fulfillment', 'expectations', 0, 'destination')]);
            self::assertSame(['campaign_id' => 'spring', 'gclid' => 'abc-123'], $order['attribution'] ?? null);
            $whole = (string) wp_json_encode($order);
            foreach (['ada@example.com', 'Lovelace', 'Vitosha', '+359'] as $private) {
                self::assertStringNotContainsString($private, $whole, 'what the buyer gave the shop is not the agent\'s to read back');
            }
            // Sent: the line is fulfilled, and the order says when it left.
            $this->db()->query((string) $this->db()->prepare('DELETE FROM %i WHERE type = %s', $this->db()->prefix . 'orillacart_jobs', TellAgentOfOrder::TYPE));
            $this->actAs('administrator');
            foreach ($this->data($this->request('GET', "/orders/{$number}"))['status'] === 'processing' ? ['shipped'] : ['processing', 'shipped'] as $status) {
                $moved = $this->request('PUT', "/orders/{$number}/status", ['status' => $status], nonce: true);
                self::assertSame(200, $moved->get_status(), $status . ': ' . (string) wp_json_encode($moved->get_data()));
            }
            wp_set_current_user(0);
            $sent = json_decode((string) wp_json_encode($read($agent, self::AGENT, $number)->get_data()), true);
            self::assertIsArray($sent);
            self::assertSame([1, 'fulfilled', 'shipped'], [self::at($sent, 'line_items', 0, 'quantity', 'fulfilled'), self::at($sent, 'line_items', 0, 'status'), self::at($sent, 'fulfillment', 'events', 0, 'type')]);

            // PLAN 684: the agent is told, at the address its profile names: the order whole, signed by the shop.
            self::assertCount(0, $told, 'queued with the change, sent by a worker');
            $runner = self::kernel()->container()->get(JobRunner::class);
            self::assertInstanceOf(JobRunner::class, $runner);
            while ($runner->work(['webhooks'], 10, 'test')->count() > 0);
            self::assertCount(1, $told, 'the changes that came together are one message');
            $message = $told[0] ?? null;
            self::assertIsArray($message);
            $headers = [];
            foreach ($message['headers'] as $name => $value) {
                if (\is_string($name) && \is_string($value)) {
                    $headers[strtolower($name)] = $value;
                }
            }
            $update = json_decode($message['body'], true);
            self::assertSame([(string) $number, 'fulfilled', 'success'], [self::at($update, 'id'), self::at($update, 'line_items', 0, 'status'), self::at($update, 'ucp', 'status')]);
            self::assertStringNotContainsString('ada@example.com', $message['body']);
            self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $headers['webhook-id'] ?? '');
            self::assertEqualsWithDelta(time(), (int) ($headers['webhook-timestamp'] ?? 0), 120);
            self::assertSame('profile="' . home_url('/.well-known/ucp') . '"', $headers['ucp-agent'] ?? null);
            // Checked as a platform would: with the key the shop's profile publishes, over what was sent.
            $keys = self::kernel()->container()->get(ShopSigningKeys::class);
            self::assertInstanceOf(ShopSigningKeys::class, $keys);
            $claimed = MessageSignatures::claimed($headers['signature-input'] ?? '', $headers['signature'] ?? '');
            self::assertCount(1, $claimed);
            self::assertSame(['@method', '@authority', '@path', '@query', 'content-digest', 'content-type', 'ucp-agent'], $claimed[0]->components);
            $sentAs = new SignedMessage('POST', 'agent.example', '/webhooks/orders', 'shop=7', $headers, $message['body']);
            self::assertTrue(MessageSignatures::bodyIsDigested($sentAs, ['sha-256']));
            $key = array_values(array_filter($keys->published(), static fn(array $key): bool => $key['kid'] === $claimed[0]->keyId()))[0] ?? null;
            self::assertIsArray($key, 'the key that signed is one the profile publishes');
            $base = MessageSignatures::base($claimed[0], $sentAs);
            self::assertIsString($base);
            self::assertTrue(PublicJwk::verifies($key, $base, $claimed[0]->signature));
            self::assertFalse(PublicJwk::verifies($key, str_replace('shop=7', 'shop=8', $base), $claimed[0]->signature));
            // Money given back is an adjustment, written below zero, with the line it was for.
            $this->actAs('administrator');
            self::assertSame(200, $this->request('POST', "/orders/{$number}/paid", [], nonce: true)->get_status());
            $refunded = $this->request('POST', "/orders/{$number}/refunds", ['amount' => '33.33', 'lines' => [['line' => 0, 'quantity' => 1]], 'outside' => true], nonce: true);
            self::assertContains($refunded->get_status(), [200, 201], (string) wp_json_encode($refunded->get_data()));
            wp_set_current_user(0);
            $after = json_decode((string) wp_json_encode($read($agent, self::AGENT, $number)->get_data()), true);
            self::assertIsArray($after);
            self::assertSame(['refund', 'completed', [['type' => 'total', 'amount' => -3333]], [['id' => 'li_0', 'quantity' => -1]]], [self::at($after, 'adjustments', 0, 'type'), self::at($after, 'adjustments', 0, 'status'), self::at($after, 'adjustments', 0, 'totals'), self::at($after, 'adjustments', 0, 'line_items')]);
            self::assertSame([['original' => 1, 'total' => 0, 'fulfilled' => 0], 'removed'], [self::at($after, 'line_items', 0, 'quantity'), self::at($after, 'line_items', 0, 'status')]);

            // The refund is another change to tell of; a test order's changes are told to nobody (design 62).
            $jobs = $this->db()->prefix . 'orillacart_jobs';
            $waiting = fn(): int => (int) $this->db()->get_var((string) $this->db()->prepare('SELECT COUNT(*) FROM %i WHERE type = %s', $jobs, TellAgentOfOrder::TYPE));
            self::assertSame(1, $waiting());
            $this->db()->query((string) $this->db()->prepare('DELETE FROM %i WHERE type = %s', $jobs, TellAgentOfOrder::TYPE));
            $this->db()->query((string) $this->db()->prepare('UPDATE %i SET test = 1 WHERE id = %d', $this->db()->prefix . 'orillacart_orders', $number));
            $updates = self::kernel()->container()->get(AgentOrderUpdates::class);
            self::assertInstanceOf(AgentOrderUpdates::class, $updates);
            $updates->changed($number);
            self::assertSame(0, $waiting());
            // A real order again: a test order is no agent's sale (PLAN 1153), and what follows is about a sale.
            $this->db()->query((string) $this->db()->prepare('UPDATE %i SET test = 0 WHERE id = %d', $this->db()->prefix . 'orillacart_orders', $number));

            // PLAN 1019: days later the session is still the order's, without what it held of the buyer; one that
            // became no order is gone.
            $sessions = $this->db()->prefix . 'orillacart_agent_checkouts';
            $create->set_header('Idempotency-Key', 'key-' . uniqid());
            $left = self::at(json_decode((string) wp_json_encode(rest_do_request($create)->get_data()), true), 'id');
            self::assertIsString($left);
            $this->db()->query((string) $this->db()->prepare('UPDATE %i SET expires_at = %s WHERE id IN (%s, %s)', $sessions, gmdate('Y-m-d H:i:s', time() - 3 * 86400), $session['id'], $left));
            $later = self::kernel()->container()->get(AgentCheckouts::class);
            self::assertInstanceOf(AgentCheckouts::class, $later);
            $later->forgetOld();
            self::assertSame(['1', '0'], [
                $this->db()->get_var((string) $this->db()->prepare('SELECT COUNT(*) FROM %i WHERE id = %s AND order_id = %d AND shown IS NULL AND address IS NULL AND context IS NULL AND attribution IS NOT NULL', $sessions, $session['id'], $number)),
                $this->db()->get_var((string) $this->db()->prepare('SELECT COUNT(*) FROM %i WHERE id = %s', $sessions, $left)),
            ]);
            self::assertSame(200, $read($agent, self::AGENT, $number)->get_status(), 'the agent still reads its order');
            self::assertSame(404, $read($stranger, self::OTHER_AGENT, $number)->get_status());

            // PLAN 693: add-ons and extension scripts hear that an agent's checkout became an order, and from which platform.
            $heard = new \ArrayObject();
            $listener = static function (mixed ...$arguments) use ($heard): void {
                $heard->append($arguments);
            };
            add_action('orillacart_agent_checkout_completed', $listener, 10, 2);
            try {
                $create->set_header('Idempotency-Key', 'key-' . uniqid());
                $second = json_decode((string) wp_json_encode(rest_do_request($create)->get_data()), true);
                self::assertIsString(self::at($second, 'id'), (string) wp_json_encode($second));
                $token = $checkouts->handover($this->handoverOf(self::at($second, 'id')));
                self::assertIsString($token);
                $reads = self::kernel()->container()->get(CartReads::class);
                \assert($reads instanceof CartReads);
                $placing = self::kernel()->container()->get(CartPlacing::class);
                \assert($placing instanceof CartPlacing);
                $cartId = $reads->contents(new CartOwner($token))?->cartId;
                self::assertIsInt($cartId);
                $placing->placing($cartId, $number);
            } finally {
                remove_action('orillacart_agent_checkout_completed', $listener, 10);
            }
            self::assertSame([[$number, 'agent.example']], $heard->getArrayCopy());

            // PLAN 695: what the screen is given. An error an agent met is kept for the owner; one that says
            // nothing of an agent's trouble (no such session) is not.
            $create->set_header('Idempotency-Key', 'key-' . uniqid());
            $create->set_body((string) wp_json_encode(['line_items' => [['item' => ['id' => 'prod_999999999'], 'quantity' => 1]]]));
            rest_do_request($create);
            $this->orderAsAgent($agent, self::AGENT, 999999999, true);
            $this->actAs('administrator');
            $activity = self::at(json_decode((string) wp_json_encode($this->request('GET', '/agent-commerce')->get_data()), true), 'activity');
            wp_set_current_user(0);
            self::assertSame(30, self::at($activity, 'days'));
            $mine = array_values(array_filter(\is_array(self::at($activity, 'platforms')) ? self::at($activity, 'platforms') : [], static fn(mixed $row): bool => \is_array($row) && ($row['platform'] ?? null) === 'agent.example'));
            self::assertSame([['platform' => 'agent.example', 'started' => 3, 'handed' => 0, 'completed' => 2, 'last' => gmdate('Y-m-d'), 'abandoned' => 1]], array_map(static fn(array $row): array => array_diff_key($row, ['orders' => 0, 'total' => 0]), $mine));
            $errors = array_values(array_filter(\is_array(self::at($activity, 'errors')) ? self::at($activity, 'errors') : [], static fn(mixed $error): bool => \is_array($error) && ($error['platform'] ?? null) === 'agent.example'));
            // PLAN 1092: what went wrong here came from requests no signature proved the platform's (unsigned, or with
            // a key its profile does not publish): kept under no platform, once a minute at most.
            self::assertSame([], $errors, 'a session that still lacks the buyer\'s email is no error, nor is an order that is not there, and the rest was not proven the platform\'s');
            $unproven = array_values(array_filter(\is_array(self::at($activity, 'errors')) ? self::at($activity, 'errors') : [], static fn(mixed $error): bool => \is_array($error) && ($error['platform'] ?? null) === 'An agent that did not sign its request'));
            self::assertNotSame([], $unproven, 'kept under no platform, and named in words');
            self::assertContains(self::at($unproven, 0, 'code'), ['item_unavailable', 'key_not_found', 'signature_missing']);
        } finally {
            remove_filter('pre_http_request', $profile, 10);
            $_SERVER['REQUEST_URI'] = $address;
            $this->db()->query((string) $this->db()->prepare('DELETE FROM %i WHERE type = %s', $this->db()->prefix . 'orillacart_jobs', TellAgentOfOrder::TYPE));
            $wasOn === false ? delete_option(OptionAgentCommerceSwitch::OPTION) : update_option(OptionAgentCommerceSwitch::OPTION, $wasOn);
            $this->db()->query("DELETE FROM {$this->db()->prefix}orillacart_order_facets WHERE kind = 'source' AND value = 'agent:agent.example'");
            $this->db()->query("DELETE FROM {$this->db()->prefix}orillacart_agent_activity WHERE platform = 'agent.example'");
            delete_option(OptionAgentErrors::OPTION);
        }
    }

    /**
     * Design 76: a platform changes the code of a buyer's yes for tokens. Sent three times at once, the code gives
     * at most one pair, and one link; the buyer whose account is linked reads their own orders through it, placed
     * anywhere, and nobody else's.
     */
    public function testACodeChangedThreeTimesAtOnceGivesOnePairAndItsBuyerReadsTheirOwnOrders(): void
    {
        $client = 'https://platform.example/oauth/client.json';
        $redirect = 'https://platform.example/callback';
        $were = [];
        foreach ([OptionAgentCommerceSwitch::OPTION => '1', OptionAgentLinkSettings::OPTION => '1', OptionAgentLinkSettings::PLATFORMS => ['platform.example']] as $option => $value) {
            $were[$option] = get_option($option);
            update_option($option, $value);
        }
        $profile = self::agentsProfile();
        $document = static fn(mixed $pre, array $args, string $url): mixed => $url !== $client ? $pre : [
            // Not kept by the shop: the test leaves nothing of it behind.
            'headers' => ['cache-control' => 'no-store'],
            'body' => (string) wp_json_encode(['client_id' => $client, 'redirect_uris' => [$redirect]]),
            'response' => ['code' => 200, 'message' => 'OK'],
            'cookies' => [],
            'filename' => null,
        ];
        add_filter('pre_http_request', $profile, 10, 3);
        add_filter('pre_http_request', $document, 10, 3);
        $customer = wp_insert_user(['user_login' => 'linked_' . uniqid(), 'user_email' => 'linked.' . uniqid() . '@example.com', 'user_pass' => wp_generate_password(), 'role' => WordPressAccounts::ROLE]);
        self::assertIsInt($customer);
        try {
            delete_transient('orillacart_ucp_agent_' . md5(self::AGENT));
            $code = function () use ($client, $redirect, $customer): array {
                $links = self::kernel()->container()->get(AgentLinks::class);
                self::assertInstanceOf(AgentLinks::class, $links);
                $verifier = bin2hex(random_bytes(32));
                $request = $links->authorization(['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256']);
                parse_str((string) wp_parse_url($links->approve($request, $customer), \PHP_URL_QUERY), $back);
                self::assertIsString($back['code'] ?? null);

                return ['grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code' => $back['code'], 'code_verifier' => $verifier];
            };
            $exchange = AtOnce::request('POST', '/ucp/oauth/token', $code(), nonce: false);

            $answers = AtOnce::together($exchange, $exchange, $exchange);

            self::assertLessThanOrEqual(1, \count($this->statuses($answers, 200)), $this->told($answers));
            self::assertCount(3, [...$this->statuses($answers, 200), ...$this->statuses($answers, 400)], $this->told($answers));
            self::assertLessThanOrEqual(1, (int) $this->rows('agent_links'), 'one code, at most one link');

            // Linked once more, one request: the buyer's own order is theirs to read, another's is not.
            $token = new \WP_REST_Request('POST', self::NAMESPACE . '/ucp/oauth/token');
            $token->set_header('Content-Type', 'application/json');
            $token->set_body((string) wp_json_encode($code()));
            $access = self::at(json_decode((string) wp_json_encode(rest_do_request($token)->get_data()), true), 'access_token');
            self::assertIsString($access);
            self::assertSame('1', $this->rows('agent_links'));
            $mine = AtOnce::request('POST', '/checkout', $this->order('cash_on_delivery'), cart: $this->cart(), user: $customer);
            $theirs = AtOnce::request('POST', '/checkout', $this->order('cash_on_delivery', 'bo@example.com'), cart: $this->cart());
            self::assertSame([201, 201], $this->statuses(AtOnce::together($mine, $theirs), 201));
            $ids = static fn(array $column): array => array_values(array_map(static fn(mixed $id): string => \is_string($id) ? $id : '', $column));
            $own = $ids($this->db()->get_col((string) $this->db()->prepare('SELECT id FROM %i WHERE customer_id = %d', $this->db()->prefix . 'orillacart_orders', $customer)));
            self::assertCount(1, $own);
            $other = array_values(array_diff($ids($this->db()->get_col("SELECT id FROM {$this->db()->prefix}orillacart_orders")), $own));
            self::assertCount(1, $other);
            wp_set_current_user(0);
            $read = static function (string $order, ?string $bearer): \WP_REST_Response {
                $request = new \WP_REST_Request('GET', self::NAMESPACE . '/ucp/orders/' . $order);
                $request->set_header('UCP-Agent', 'profile="' . self::AGENT . '"');
                if ($bearer !== null) {
                    $request->set_header('Authorization', 'Bearer ' . $bearer);
                }

                return rest_do_request($request);
            };
            $order = json_decode((string) wp_json_encode($read($own[0], $access)->get_data()), true);
            self::assertSame($own[0], self::at($order, 'id'), (string) wp_json_encode($order));
            self::assertIsArray($order);
            self::assertArrayNotHasKey('checkout_id', $order, 'placed at the shop\'s own checkout: no session of anyone\'s');
            self::assertStringNotContainsString('Vitosha', (string) wp_json_encode($order), 'as any order is shown to an agent: without the street');
            self::assertSame(404, $read($other[0], $access)->get_status());
            self::assertSame([401, 'signature_missing'], [$read($own[0], null)->get_status(), self::code($read($own[0], null))]);
        } finally {
            remove_filter('pre_http_request', $profile, 10);
            remove_filter('pre_http_request', $document, 10);
            $this->db()->query("DELETE FROM {$this->db()->prefix}orillacart_agent_links");
            $this->db()->query((string) $this->db()->prepare('DELETE FROM %i WHERE customer_id = %d', $this->db()->prefix . 'orillacart_carts', $customer));
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($customer);
            foreach ($were as $option => $was) {
                $was === false ? delete_option($option) : update_option($option, $was);
            }
            delete_option(OptionAgentErrors::OPTION);
            wp_set_current_user(0);
        }
    }

    private static function at(mixed $value, int|string ...$path): mixed
    {
        foreach ($path as $step) {
            $value = \is_array($value) ? ($value[$step] ?? null) : null;
        }

        return $value;
    }

    private static function code(\WP_REST_Response $response): mixed
    {
        $data = json_decode((string) wp_json_encode($response->get_data()), true);

        return \is_array($data) ? $data['code'] ?? null : null;
    }

    /** What the buyer's link names an agent's session by. */
    private function handoverOf(mixed $id): string
    {
        self::assertIsString($id);

        return (string) $this->db()->get_var((string) $this->db()->prepare('SELECT handover_id FROM %i WHERE id = %s', $this->db()->prefix . 'orillacart_agent_checkouts', $id));
    }

    /** GET /ucp/orders/{id} as the platform's agent sends it: signed with its key, or not at all. */
    private function orderAsAgent(SigningAgent $agent, string $profile, int $order, bool $signed): \WP_REST_Response
    {
        $route = self::NAMESPACE . '/ucp/orders/' . $order;
        $headers = ['UCP-Agent' => 'profile="' . $profile . '"'];
        $headers += $signed ? $agent->sign('GET', SignedMessage::authorityOf(rest_url()), '/' . rest_get_url_prefix() . $route, $headers, '') : [];
        $request = new \WP_REST_Request('GET', $route);
        foreach ($headers + ['Host' => 'shop.example', 'Request-Id' => 'req-' . uniqid()] as $name => $value) {
            $request->set_header($name, $value);
        }
        $_SERVER['REQUEST_URI'] = '/' . rest_get_url_prefix() . $route;
        $response = rest_do_request($request);
        // PLAN 675: the order, or its refusal, is what UCP's published schema says it is.
        self::assertNull(UcpSchemas::wrongAnswer($route, $response));

        return $response;
    }

    /**
     * The agent's profile, answered here in place of the web: read once and remembered by the shop, so the
     * requests sent at once need not fetch it.
     *
     * @param array<string, list<array<string, string>>> $keys the public keys each profile publishes, by its address
     * @param \ArrayObject<int, array{headers: array<mixed>, body: string}>|null $told what the shop posts to the agent's address for order updates, which its profile then names
     *
     * @return \Closure(mixed, array<mixed>, string): mixed
     */
    private static function agentsProfile(array $keys = [], ?\ArrayObject $told = null): \Closure
    {
        return static function (mixed $pre, array $args, string $url) use ($keys, $told): mixed {
            if ($told !== null && $url === self::AGENT_HEARS_AT) {
                $told->append(['headers' => \is_array($args['headers'] ?? null) ? $args['headers'] : [], 'body' => \is_string($args['body'] ?? null) ? $args['body'] : '']);

                return ['headers' => [], 'body' => '{"ucp":{"version":"' . Ucp::VERSION . '"}}', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
            }
            if (!isset($keys[$url]) && $url !== self::AGENT) {
                return $pre;
            }
            $capabilities = [];
            foreach (array_keys(Ucp::CAPABILITIES) as $name) {
                $capabilities[$name] = [['version' => Ucp::VERSION]];
            }
            if ($told !== null && $url === self::AGENT) {
                $capabilities[Ucp::ORDER][0]['config'] = ['webhook_url' => self::AGENT_HEARS_AT];
            }

            return ['headers' => [], 'body' => (string) wp_json_encode(['ucp' => ['version' => Ucp::VERSION, 'capabilities' => $capabilities], 'keys' => $keys[$url] ?? []]), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function order(string $payment, string $email = 'ada@example.com'): array
    {
        return [
            'email' => $email,
            'billing' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
            'shipping_option' => 'rate:' . $this->rate,
            'payment' => $payment,
        ];
    }

    /**
     * The answers' statuses from one to another, or the one status alone.
     *
     * @param list<array{status: int, data: mixed, mails: list<string>, log: string}> $answers
     *
     * @return list<int>
     */
    private function statuses(array $answers, int $from, ?int $to = null): array
    {
        return array_values(array_filter(array_column($answers, 'status'), static fn(int $status): bool => $to === null ? $status === $from : $status === $from || $status >= $to));
    }

    /**
     * @param list<array{status: int, data: mixed, mails: list<string>, log: string}> $answers
     */
    private function told(array $answers): string
    {
        return (string) wp_json_encode($answers);
    }

    private function available(): int
    {
        $stock = self::kernel()->container()->get(StockService::class);
        self::assertInstanceOf(StockService::class, $stock);

        $available = $stock->stock(StockItemRef::product($this->product))->available;
        self::assertIsInt($available);

        return $available;
    }

    private function id(\WP_REST_Response $response): int
    {
        $id = $this->data($response)['id'] ?? null;
        self::assertIsInt($id);

        return $id;
    }

    private function rows(string $table): string
    {
        $wpdb = $this->db();
        $count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_{$table}");
        self::assertIsString($count);

        return $count;
    }

    private function db(): \wpdb
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb;
    }

    private function clean(): void
    {
        $wpdb = $this->db();
        foreach (['delivery_bookings', 'agent_checkouts', 'abandoned_carts', 'invoices', 'refunds', 'payments', 'payment_methods', 'order_lines', 'orders', 'cart_lines', 'carts', 'shipping_rates', 'carriers', 'stock_levels', 'stockrooms', 'variations', 'products'] as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
        }
        foreach (array_keys(wp_load_alloptions()) as $option) {
            if (str_starts_with((string) $option, '_transient_orillacart_paypal_')) {
                delete_transient(substr((string) $option, \strlen('_transient_')));
            }
        }
    }
}

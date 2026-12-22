<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Tests\Fixtures\Extension\AskedAddOn;

/**
 * What the test site's add-on is asked before a change (design 84, PLAN 1299), as the site wires it: orders through the
 * shop's routes, products through WordPress's own ways of deleting a post.
 */
final class AskedAddOnsTest extends RestTestCase
{
    /** @var list<int> */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        AskedAddOn::forget();
    }

    protected function tearDown(): void
    {
        AskedAddOn::forget();
        foreach ($this->posts as $id) {
            wp_delete_post($id, true);
        }
        $this->request('DELETE', '/test-data', nonce: true);
        parent::tearDown();
    }

    public function testAnOrderStaysWhileAnAddOnSaysSo(): void
    {
        $this->expectErrorLog();
        $order = $this->order();
        AskedAddOn::$answer = static fn(): string => 'Booked at 100% <today>.';

        $refused = $this->request('PUT', "/orders/{$order}/status", ['status' => 'cancelled'], nonce: true);
        self::assertSame(422, $refused->get_status());
        self::assertSame(['orillacart_plugin_refused', 'Booked at 100% <today>.'], [$this->data($refused)['code'], $this->data($refused)['message']]);

        AskedAddOn::$answer = null;
        self::assertSame(200, $this->request('PUT', "/orders/{$order}/status", ['status' => 'cancelled'], nonce: true)->get_status());
        AskedAddOn::$answer = static fn(): never => throw new \RuntimeException('Broken add-on');
        self::assertSame('orillacart_plugin_no_answer', $this->data($this->request('DELETE', "/orders/{$order}", nonce: true))['code']);
        self::assertSame(200, $this->request('GET', "/orders/{$order}")->get_status());

        AskedAddOn::$answer = null;
        self::assertSame(204, $this->request('DELETE', "/orders/{$order}", nonce: true)->get_status());
        self::assertSame(["place_order {$order}", "cancel_order {$order}", "cancel_order {$order}", "delete_order {$order}", "delete_order {$order}"], AskedAddOn::$asked);
    }

    public function testAnAddOnThatCallsOutWhileAskedCountsAsANo(): void
    {
        $this->expectErrorLog();
        $product = $this->product();
        // Answered here, should the shop's check (RequestsOutsideTransactions) let it pass.
        $answered = static fn(): array => ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        add_filter('pre_http_request', $answered);
        AskedAddOn::$answer = static function (): ?string {
            wp_remote_get('https://calendar.example.com/');

            return null;
        };
        try {
            self::assertFalse(wp_delete_post($product, true));
        } finally {
            remove_filter('pre_http_request', $answered);
        }

        self::assertInstanceOf(\WP_Post::class, get_post($product));
    }

    public function testAProductStaysThroughWordPresssRestApiWhichSaysWhy(): void
    {
        $product = $this->product();
        AskedAddOn::$answer = static fn(): string => 'It has appointments.';
        $request = new \WP_REST_Request('DELETE', rest_get_route_for_post($product));
        $request->set_param('force', true);

        $answer = rest_do_request($request);

        self::assertSame(422, $answer->get_status());
        self::assertSame(['orillacart_plugin_refused', 'It has appointments.'], [$this->data($answer)['code'], $this->data($answer)['message']]);
        self::assertInstanceOf(\WP_Post::class, get_post($product));
    }

    public function testEmptyingTheTrashLeavesAProductAnAddOnKeepsAndGoesOn(): void
    {
        $kept = $this->product();
        $gone = $this->product();
        foreach ([$kept, $gone] as $product) {
            wp_trash_post($product);
            update_post_meta($product, '_wp_trash_meta_time', 1);
        }
        self::assertSame([], AskedAddOn::$asked, 'the trash is not for good');
        AskedAddOn::$answer = static fn(int $product): ?string => $product === $kept ? 'It has appointments.' : null;

        wp_scheduled_delete();

        self::assertSame('trash', get_post_status($kept));
        self::assertNull(get_post($gone));
    }

    public function testWhatTheShopTakesBackItselfIsNotAskedAbout(): void
    {
        $product = $this->product();
        AskedAddOn::$answer = static fn(): string => 'Never.';

        new WordPressProductPosts()->delete($product);

        self::assertNull(get_post($product));
        self::assertSame([], AskedAddOn::$asked);
    }

    private function product(): int
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Asked about', 'post_status' => 'publish']);
        self::assertIsInt($id);
        $this->posts[] = $id;
        self::assertSame(200, $this->request('PUT', "/products/{$id}", ['price' => '10', 'type' => 'virtual'], nonce: true)->get_status());

        return $id;
    }

    /** A test order, unpaid, so whatever a failed test leaves goes with the test data. */
    private function order(): int
    {
        $billing = ['first_name' => 'Ada', 'last_name' => 'Buyer', 'street' => '1 Main St', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'];
        $placed = $this->request('POST', '/orders', ['email' => 'asked@example.com', 'billing' => $billing, 'items' => [['product_id' => $this->product(), 'quantity' => 1]], 'paid' => false, 'test' => true], nonce: true);
        self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
        $number = $this->data($placed)['number'];
        self::assertIsInt($number);

        return $number;
    }
}

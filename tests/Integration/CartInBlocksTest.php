<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;

/**
 * The cart page made of blocks (design 86): the owner's arrangement is what shows, and only the state that holds.
 */
final class CartInBlocksTest extends RestTestCase
{
    private int $lamp;

    protected function setUp(): void
    {
        parent::setUp();
        unset($_COOKIE[CartCookie::NAME]);
        $this->actAs('administrator');
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Brass lamp', 'post_status' => 'publish']);
        self::assertIsInt($id);
        $this->lamp = $id;
        self::assertSame(200, $this->request('PUT', "/products/{$id}", ['price' => '30', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        unset($_COOKIE[CartCookie::NAME]);
        wp_delete_post($this->lamp, true);
        foreach (['jobs', 'cart_lines', 'carts'] as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
        }
        parent::tearDown();
    }

    public function testABlockThatHoldsNothingShowsTheDefaultLayout(): void
    {
        $empty = do_blocks('<!-- wp:orillacart/cart /-->');
        self::assertStringContainsString('Your cart is empty.', $empty);
        self::assertStringContainsString('data-orillacart-state="orillacart/empty-cart"', $empty);
        self::assertStringNotContainsString('data-orillacart-part="cart-items"', $empty);

        $this->fill();
        $cart = do_blocks('<!-- wp:orillacart/cart /-->');
        self::assertSame(['cart-before', 'cart-items', 'cart-totals', 'cart-notices', 'cart-coupons', 'cart-actions', 'cart-cross-sells', 'cart-after'], self::parts($cart));
        self::assertStringNotContainsString('Your cart is empty.', $cart);
        self::assertStringContainsString('<div class="orillacart-part" data-orillacart-part="cart-cross-sells"></div>', $cart, 'a part with nothing to show is there, empty, for the script to fill');
    }

    public function testTheOwnersArrangementShows(): void
    {
        $page = '<!-- wp:orillacart/cart --><!-- wp:orillacart/filled-cart -->'
            . '<!-- wp:orillacart/cart-totals /--><!-- wp:paragraph --><p>We pack by hand.</p><!-- /wp:paragraph -->'
            . '<!-- wp:group --><div class="wp-block-group"><!-- wp:orillacart/cart-items /--></div><!-- /wp:group -->'
            . '<!-- wp:orillacart/cart-actions {"showShop":false} /-->'
            . '<!-- /wp:orillacart/filled-cart --><!-- wp:orillacart/empty-cart --><!-- wp:paragraph --><p>Nothing yet!</p><!-- /wp:paragraph --><!-- /wp:orillacart/empty-cart --><!-- /wp:orillacart/cart -->';

        $empty = do_blocks($page);
        self::assertStringContainsString('Nothing yet!', $empty);
        self::assertStringNotContainsString('We pack by hand.', $empty);
        self::assertStringNotContainsString('Your cart is empty.', $empty);

        $this->fill();
        $cart = do_blocks($page);
        self::assertSame(['cart-before', 'cart-totals', 'cart-items', 'cart-actions', 'cart-after'], self::parts($cart));
        self::assertStringContainsString('We pack by hand.', $cart);
        self::assertStringNotContainsString('Nothing yet!', $cart);
        self::assertStringNotContainsString('Continue shopping', $cart);
    }

    public function testAStateThePageDoesNotHoldIsDrawnAsTheShopHasIt(): void
    {
        $page = '<!-- wp:orillacart/cart --><!-- wp:orillacart/empty-cart --><!-- wp:paragraph --><p>Nothing yet!</p><!-- /wp:paragraph --><!-- /wp:orillacart/empty-cart --><!-- /wp:orillacart/cart -->';
        $this->fill();

        $cart = do_blocks($page);
        self::assertContains('cart-items', self::parts($cart));
        self::assertStringNotContainsString('Nothing yet!', $cart);
    }

    public function testAPartOutsideTheCartShowsNothing(): void
    {
        $this->fill();

        self::assertSame('', do_blocks('<!-- wp:orillacart/cart-items /-->'));
        do_blocks('<!-- wp:orillacart/cart /-->');
        self::assertSame('', do_blocks('<!-- wp:orillacart/cart-items /-->'), 'nor after a cart on the same page');
    }

    public function testTheStateNotShownIsNotRendered(): void
    {
        $rendered = [];
        $watch = static function (mixed $html, array $block) use (&$rendered): mixed {
            $rendered[] = $block['blockName'];

            return $html;
        };
        add_filter('render_block', $watch, 10, 2);
        try {
            do_blocks('<!-- wp:orillacart/cart --><!-- wp:orillacart/filled-cart --><!-- wp:orillacart/cart-items /--><!-- /wp:orillacart/filled-cart --><!-- wp:orillacart/empty-cart /--><!-- /wp:orillacart/cart -->');
        } finally {
            remove_filter('render_block', $watch);
        }

        self::assertContains('orillacart/empty-cart', $rendered);
        self::assertNotContains('orillacart/filled-cart', $rendered);
        self::assertNotContains('orillacart/cart-items', $rendered);
        self::assertCount(1, array_keys($rendered, 'orillacart/cart', true), 'the cart itself once');
    }

    public function testWhatAddOnsPrintAroundTheCartStillShows(): void
    {
        $print = static function (): void {
            echo '<p>' . esc_html((string) current_action()) . '</p>';
        };
        $slots = ['orillacart_cart_before', 'orillacart_cart_after_totals', 'orillacart_cart_after'];
        foreach ($slots as $slot) {
            add_action($slot, $print);
        }
        try {
            $this->fill();
            $cart = do_blocks('<!-- wp:orillacart/cart /-->');
        } finally {
            foreach ($slots as $slot) {
                remove_action($slot, $print);
            }
        }
        foreach ($slots as $slot) {
            self::assertSame(1, substr_count($cart, "<p>{$slot}</p>"));
        }
    }

    public function testTheEditorDrawsAPartFromAnExample(): void
    {
        self::assertStringContainsString('An example product', do_blocks('<!-- wp:orillacart/cart-items {"preview":true} /-->'));
        self::assertStringContainsString('55.00', do_blocks('<!-- wp:orillacart/cart-totals {"preview":true} /-->'));
        $this->fill();
        self::assertStringNotContainsString('An example product', do_blocks('<!-- wp:orillacart/cart --><!-- wp:orillacart/filled-cart --><!-- wp:orillacart/cart-items {"preview":true} /--><!-- /wp:orillacart/filled-cart --><!-- /wp:orillacart/cart -->'), 'in a cart, the shopper\'s');
    }

    private function fill(): void
    {
        $added = $this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $header = $added->get_headers()['Set-Cookie'] ?? '';
        self::assertIsString($header);
        $_COOKIE[CartCookie::NAME] = substr($header, \strlen(CartCookie::NAME) + 1, 64);
    }

    /**
     * @return list<string>
     */
    private static function parts(string $html): array
    {
        preg_match_all('/data-orillacart-part="([a-z-]+)"/', $html, $found);

        return $found[1];
    }
}

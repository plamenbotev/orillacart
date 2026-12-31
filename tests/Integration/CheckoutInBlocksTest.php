<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Application\DownloadService;
use OrillaCart\Catalog\Application\Dto\UploadDownload;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Checkout\Application\Dto\ShippingChoiceView;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Settings\Infrastructure\WordPress\OptionLegalSettingsRepository;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Tests\Fixtures\TemporaryPrivateFiles;

/**
 * The checkout form made of blocks (design 86): the owner's arrangement shows, and none keeps the shop from orders.
 */
final class CheckoutInBlocksTest extends RestTestCase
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
        // A new shop takes no payment yet.
        self::assertSame(200, $this->request('PUT', '/payment-methods/bank_transfer', ['name' => 'Bank transfer', 'active' => true], nonce: true)->get_status());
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
        $this->fill();

        $checkout = do_blocks('<!-- wp:orillacart/checkout /-->');

        self::assertSame(
            ['contact', 'billing-address', 'business', 'shipping-address', 'shipping', 'note', 'questions', 'payment', 'account', 'items', 'coupons', 'gift-cards', 'totals', 'terms', 'place-order'],
            self::blocks($checkout),
        );
        preg_match_all('/data-orillacart-part="([a-z-]+)"/', $checkout, $redrawn);
        self::assertSame(['checkout-shipping', 'checkout-payment', 'checkout-items', 'checkout-coupons', 'checkout-gift-cards', 'checkout-totals', 'checkout-place-order'], $redrawn[1], 'what the shopper fills in is not drawn anew');
        self::assertTakesAnOrder($checkout);
    }

    public function testTheReceiptSaysHowToContinueWhenTheShopCouldNotSaveAPaymentForm(): void
    {
        $templates = self::kernel()->container()->get(TemplateRenderer::class);
        self::assertInstanceOf(TemplateRenderer::class, $templates);
        $draw = static fn(bool $retry): string => $templates->render('storefront/_order_pay_now.html.twig', [
            'payment_form_unavailable' => true,
            'order' => ['payment_gateway' => 'card', 'amount_due' => '15', 'currency' => 'EUR'],
            'receipt' => 'the-order',
            'pay_methods' => $retry ? [new PaymentOptionView('card', 'Card', '')] : [],
        ]);
        $retry = $draw(true);
        self::assertStringContainsString('The shop will check the earlier payment first.', $retry);
        self::assertStringContainsString('data-orillacart-pay-now="the-order"', $retry);
        $wait = $draw(false);
        self::assertStringContainsString('Contact the shop about this order before paying again.', $wait);
        self::assertStringNotContainsString('data-orillacart-pay-now', $wait);
    }

    public function testAWayToShipCostsWhatTheTotalsCountForIt(): void
    {
        $templates = self::kernel()->container()->get(TemplateRenderer::class);
        self::assertInstanceOf(TemplateRenderer::class, $templates);
        $draw = static fn(bool $withTax): string => $templates->render('storefront/_checkout_shipping.html.twig', ['address_known' => true, 'summary' => [
            'needs_shipping' => true,
            'delivery' => null,
            'pickup_points' => [],
            'currency' => 'USD',
            'prices_include_tax' => $withTax,
            'shipping_option' => 'rate:1',
            'shipping_options' => [new ShippingChoiceView('rate:1', 'Ground shipping', 'Ground shipping', '7.95', '0.58', '8.53'), new ShippingChoiceView('rate:2', 'Courier', 'Express', '20', '1.45', '21.45')],
        ]]);

        self::assertMatchesRegularExpression('#>Ground shipping\s*<strong>7\.95#', $draw(false), 'the tax stands in a line of its own; one name is said once');
        self::assertMatchesRegularExpression('#>Courier: Express\s*<strong>21\.45#', $draw(true));
    }

    public function testAPictureStandsBesideWhatIsBought(): void
    {
        $file = wp_upload_bits('lamp.png', null, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        self::assertIsString($file['file']);
        $picture = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => 'Lamp', 'post_status' => 'inherit'], $file['file']);
        self::assertGreaterThan(0, $picture);
        wp_update_attachment_metadata($picture, ['width' => 1, 'height' => 1, 'file' => _wp_relative_upload_path($file['file'])]);
        self::assertNotFalse(set_post_thumbnail($this->lamp, $picture));
        try {
            $this->fill();
            foreach (['cart', 'checkout'] as $page) {
                self::assertMatchesRegularExpression('#<img[^>]+class="orillacart-line__image"[^>]*>\s*<div class="orillacart-line__text">.{0,200}Brass lamp#s', do_blocks("<!-- wp:orillacart/{$page} /-->"), $page);
            }
        } finally {
            wp_delete_attachment($picture, true);
        }
    }

    public function testTheOwnersArrangementShows(): void
    {
        $this->fill();

        $checkout = self::arranged(
            '<!-- wp:orillacart/checkout-items /--><!-- wp:orillacart/checkout-totals /-->'
            . '<!-- wp:paragraph --><p>We pack by hand.</p><!-- /wp:paragraph -->'
            . '<!-- wp:group --><div class="wp-block-group"><!-- wp:orillacart/checkout-shipping-address /--><!-- wp:orillacart/checkout-billing-address /--></div><!-- /wp:group -->'
            . '<!-- wp:orillacart/checkout-contact /--><!-- wp:orillacart/checkout-questions /--><!-- wp:orillacart/checkout-account /-->'
            . '<!-- wp:orillacart/checkout-shipping /--><!-- wp:orillacart/checkout-payment /--><!-- wp:orillacart/checkout-terms /--><!-- wp:orillacart/checkout-place-order /-->',
        );

        self::assertSame(['items', 'totals', 'shipping-address', 'billing-address', 'contact', 'questions', 'account', 'shipping', 'payment', 'terms', 'place-order'], self::blocks($checkout));
        self::assertMatchesRegularExpression('#Your order.*We pack by hand\..*Ship to a different address#s', $checkout);
        self::assertStringNotContainsString('name="note"', $checkout, 'a part an order can do without');
        self::assertTakesAnOrder($checkout);
    }

    public function testWhatAnOrderNeedsIsPutBackAboveTheOrderButton(): void
    {
        $this->fill();

        $checkout = self::arranged('<!-- wp:orillacart/checkout-items /--><!-- wp:orillacart/checkout-place-order /--><!-- wp:orillacart/checkout-contact /--><!-- wp:orillacart/checkout-payment {"metadata":{"blockVisibility":false}} /-->');

        self::assertSame('items', self::blocks($checkout)[0]);
        self::assertGreaterThan(strpos($checkout, 'orillacart-checkout__place"'), strpos($checkout, 'name="email"'), 'what the page has stays where the owner put it');
        self::assertLessThan(strpos($checkout, 'orillacart-checkout__place"'), strpos($checkout, 'name="billing.country"'));
        self::assertTakesAnOrder($checkout);

        $bare = self::arranged('<!-- wp:paragraph --><p>Only words.</p><!-- /wp:paragraph -->');
        self::assertStringContainsString('Only words.', $bare);
        self::assertTakesAnOrder($bare);
    }

    public function testAPartThePageHoldsTwiceIsDrawnOnce(): void
    {
        $this->fill();

        self::assertTakesAnOrder(self::arranged('<!-- wp:orillacart/checkout-contact /--><!-- wp:orillacart/checkout-contact /--><!-- wp:orillacart/checkout-place-order /--><!-- wp:orillacart/checkout-place-order /-->'));
    }

    public function testAPartOutsideTheCheckoutShowsNothing(): void
    {
        $this->fill();
        do_blocks('<!-- wp:orillacart/checkout /-->');

        self::assertSame('', do_blocks('<!-- wp:orillacart/checkout-contact /--><!-- wp:orillacart/checkout-place-order /-->'));
    }

    public function testTheEditorDrawsAPartFromAnExampleWithoutWhatAddOnsPrint(): void
    {
        $slots = ['orillacart_checkout_before_details', 'orillacart_checkout_after_billing', 'orillacart_checkout_after_shipping', 'orillacart_checkout_after_details', 'orillacart_checkout_before_place_order'];
        $print = static function (): void {
            echo '<p>' . esc_html((string) current_action()) . '</p>';
        };
        foreach ($slots as $slot) {
            add_action($slot, $print);
        }
        try {
            $example = '';
            foreach (['contact', 'billing-address', 'business', 'shipping-address', 'note', 'questions', 'account', 'items', 'totals', 'coupons', 'gift-cards', 'shipping', 'payment', 'terms', 'place-order'] as $part) {
                $example .= do_blocks("<!-- wp:orillacart/checkout-{$part} {\"preview\":true} /-->");
            }
            $this->fill();
            $checkout = do_blocks('<!-- wp:orillacart/checkout /-->');
        } finally {
            foreach ($slots as $slot) {
                remove_action($slot, $print);
            }
        }
        self::assertStringContainsString('An example product', $example);
        self::assertStringContainsString('60.00', $example);
        self::assertStringContainsString('Place order', $example);
        foreach ($slots as $slot) {
            self::assertSame(0, substr_count($example, "<p>{$slot}</p>"));
            // Without shipping addresses to fill in, nothing is printed after them.
            self::assertSame($slot === 'orillacart_checkout_after_shipping' && !str_contains($checkout, 'name="ship_elsewhere"') ? 0 : 1, substr_count($checkout, "<p>{$slot}</p>"), $slot);
        }
    }

    public function testBuyersOfDownloadsAreAskedForThemAtOnceWhereTheShopAsks(): void
    {
        $kernel = self::kernel()->container();
        $files = $kernel->get(DownloadService::class);
        self::assertInstanceOf(DownloadService::class, $files);
        $before = get_option(OptionLegalSettingsRepository::OPTION);
        $this->actAs('administrator');
        $guide = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Guide', 'post_status' => 'publish']);
        self::assertIsInt($guide);
        self::assertSame(200, $this->request('PUT', "/products/{$guide}", ['price' => '8', 'type' => 'virtual', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        wp_set_current_user(0);
        $file = $files->add($guide, new UploadDownload(TemporaryPrivateFiles::upload('the guide'), 'guide.pdf'));
        try {
            $this->fill($guide);
            update_option(OptionLegalSettingsRepository::OPTION, []);
            self::assertStringNotContainsString('name="downloads_now"', do_blocks('<!-- wp:orillacart/checkout /-->'));
            update_option(OptionLegalSettingsRepository::OPTION, ['ask_downloads_now' => true]);

            $checkout = do_blocks('<!-- wp:orillacart/checkout /-->');

            self::assertMatchesRegularExpression('#data-orillacart-part="checkout-place-order".*<input[^>]+name="downloads_now"[^>]*>.*type="submit"#s', $checkout, 'beside the button, and drawn anew with it');
            self::assertStringContainsString("name=\"downloads_now\" value=\"{$file->id}\"", $checkout, 'it says which files it is about');
            self::assertDoesNotMatchRegularExpression('#name="downloads_now"[^>]*checked#', $checkout, 'the customer ticks it');
        } finally {
            $before === false ? delete_option(OptionLegalSettingsRepository::OPTION) : update_option(OptionLegalSettingsRepository::OPTION, $before);
            $files->remove($guide, $file->id);
            wp_delete_post($guide, true);
        }
    }

    private static function arranged(string $blocks): string
    {
        return do_blocks("<!-- wp:orillacart/checkout --><!-- wp:orillacart/checkout-form -->{$blocks}<!-- /wp:orillacart/checkout-form --><!-- /wp:orillacart/checkout -->");
    }

    /** Each thing the order is sent with is in the form, once. */
    private static function assertTakesAnOrder(string $checkout): void
    {
        self::assertSame(1, preg_match('#<form[^>]+data-orillacart-checkout.*</form>#s', $checkout, $form));
        foreach (['name="email"', 'name="billing.country"', 'name="billing.street"', 'name="create_account"', 'name="payment"', 'name="expected_total"', 'orillacart-checkout__lines"', 'class="orillacart-total"', 'type="submit"'] as $one) {
            self::assertStringContainsString($one, $form[0]);
            if ($one !== 'name="payment"') {
                self::assertSame(1, substr_count($form[0], $one), $one);
            }
        }
    }

    private function fill(?int $product = null): void
    {
        $added = $this->request('POST', '/cart/items', ['product_id' => $product ?? $this->lamp, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $header = $added->get_headers()['Set-Cookie'] ?? '';
        self::assertIsString($header);
        $_COOKIE[CartCookie::NAME] = substr($header, \strlen(CartCookie::NAME) + 1, 64);
    }

    /**
     * @return list<string> the checkout's blocks, in the order the page has them
     */
    private static function blocks(string $html): array
    {
        preg_match_all('/class="wp-block-orillacart-checkout-(?!form)([a-z-]+)/', $html, $found);

        return $found[1];
    }
}

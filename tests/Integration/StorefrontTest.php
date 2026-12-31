<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\CategoryOrder;
use OrillaCart\Customers\Infrastructure\WordPress\OptionCustomerSettingsRepository;
use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Ordering\Application\ReceiptHandles;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Returns\Application\WithdrawalHandles;
use OrillaCart\Returns\Application\WithdrawalRequests;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionShopPagesRepository;

/**
 * The storefront in a real WordPress: the pages activation makes, the blocks on them as a shopper sees them,
 * the product page's buying form, and the routes only the storefront uses (accounts, session, shop pages).
 */
final class StorefrontTest extends RestTestCase
{
    /** @var list<int> */
    private array $posts = [];
    /** @var list<int> */
    private array $terms = [];
    private mixed $storedPages;
    private mixed $storedAccounts;
    private int $lamp;
    private int $rate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        unset($_COOKIE[CartCookie::NAME]);
        $_GET = [];
        // WordPress's login form reads the host, which a command-line run does not have.
        $_SERVER['HTTP_HOST'] ??= 'localhost';
        $this->storedPages = get_option(OptionShopPagesRepository::OPTION);
        $this->storedAccounts = get_option(OptionCustomerSettingsRepository::OPTION);

        $this->actAs('administrator');
        $this->lamp = $this->product('Brass lamp', ['price' => '40', 'sale' => ['price' => '30'], 'stock_mode' => 'always_available', 'weight' => '1']);
        $carrier = $this->request('POST', '/carriers', ['name' => 'Courier', 'rates' => [['name' => 'Bulgaria', 'price' => '5', 'regions' => ['BG']]]], nonce: true);
        self::assertSame(201, $carrier->get_status(), (string) wp_json_encode($carrier->get_data()));
        $rates = $this->data($carrier)['rates'];
        self::assertIsArray($rates);
        self::assertIsArray($rates[0]);
        self::assertIsInt($rates[0]['id']);
        $this->rate = $rates[0]['id'];
        self::assertSame(200, $this->request('PUT', '/payment-methods/bank_transfer', ['name' => 'Bank transfer', 'active' => true, 'receipt_note' => 'IBAN BG00 TEST'], nonce: true)->get_status());
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[CartCookie::NAME]);
        $_GET = [];
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        foreach ($this->terms as $term) {
            wp_delete_term($term, ProductCategoryTaxonomy::NAME);
        }
        update_option(OptionShopPagesRepository::OPTION, $this->storedPages);
        if ($this->storedAccounts === false) {
            delete_option(OptionCustomerSettingsRepository::OPTION);
        } else {
            update_option(OptionCustomerSettingsRepository::OPTION, $this->storedAccounts);
        }
        $user = get_user_by('email', 'grace@example.com');
        if ($user instanceof \WP_User) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($user->ID);
        }
        $this->clean();
        parent::tearDown();
    }

    public function testActivationMakesTheShopPagesAndLaterOnesKeepTheShopsChoices(): void
    {
        $pages = $this->pages();
        foreach (['shop' => 'products', 'cart' => 'cart', 'checkout' => 'checkout', 'account' => 'account'] as $part => $block) {
            self::assertIsInt($pages[$part], $part);
            self::assertSame('publish', get_post_status($pages[$part]));
            self::assertStringContainsString("<!-- wp:orillacart/{$block} ", (string) get_post_field('post_content', $pages[$part]));
        }

        // The shop turns the cart page off; a later activation leaves it off.
        $this->actAs('administrator');
        $saved = $this->request('PUT', '/shop-pages', ['cart' => null] + $pages, nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        $this->activate();
        self::assertNull($this->pages()['cart']);

        // A deleted page is made again.
        $deleted = $this->post('page', 'Old account page');
        update_option(OptionShopPagesRepository::OPTION, ['account' => $deleted] + $this->pages());
        wp_delete_post($deleted, true);
        $this->activate();
        $account = $this->pages()['account'];
        self::assertIsInt($account);
        self::assertNotSame($deleted, $account);
        self::assertSame('publish', get_post_status($account));
        $this->posts[] = $account;

        // The cart page made tells of the promotions above the cart.
        $gone = $this->post('page', 'Old cart page');
        update_option(OptionShopPagesRepository::OPTION, ['cart' => $gone] + $this->pages());
        wp_delete_post($gone, true);
        $this->activate();
        $cart = $this->pages()['cart'];
        self::assertIsInt($cart);
        $this->posts[] = $cart;
        self::assertSame("<!-- wp:orillacart/promotion-progress {\"align\":\"wide\"} /-->\n<!-- wp:orillacart/cart {\"align\":\"wide\"} /-->", get_post_field('post_content', $cart));

        // A page the shop unpublished stays so, after an update and an activation alike.
        wp_update_post(['ID' => $account, 'post_status' => 'draft']);
        new OptionShopPagesRepository()->upgrade('1.0.0');
        $this->activate();
        self::assertSame($account, $this->pages()['account']);
        self::assertSame('draft', get_post_status($account));
    }

    public function testOnlyShopManagersChooseTheShopPages(): void
    {
        self::assertSame(401, $this->request('GET', '/shop-pages')->get_status());
        self::assertSame(401, $this->request('PUT', '/shop-pages', ['cart' => 1], nonce: true)->get_status());
        $this->actAs('editor');
        self::assertSame(403, $this->request('PUT', '/shop-pages', ['cart' => 1], nonce: true)->get_status());

        $this->actAs('administrator');
        $pages = $this->pages();
        $draft = $this->post('page', 'Draft', 'draft');
        self::assertSame('orillacart_unknown_page', $this->data($this->request('PUT', '/shop-pages', ['cart' => $draft] + $pages, nonce: true))['code']);
        self::assertSame('orillacart_unknown_page', $this->data($this->request('PUT', '/shop-pages', ['cart' => $this->lamp] + $pages, nonce: true))['code'], 'a product is not a page');
        self::assertSame('orillacart_page_used_twice', $this->data($this->request('PUT', '/shop-pages', ['cart' => $pages['checkout']] + $pages, nonce: true))['code']);
        self::assertSame($pages, $this->data($this->request('GET', '/shop-pages')));
    }

    public function testTheShopListsPublishedProductsWithTodaysPricesByCategory(): void
    {
        $this->actAs('administrator');
        $mug = $this->product('Mug', ['price' => '12.5', 'stock_mode' => 'always_available', 'attributes' => [['name' => 'Colour', 'options' => [['name' => 'Red']]]]]);
        $draft = $this->product('Secret', ['price' => '1'], 'draft');
        $lamps = $this->category('Lamps', 2);
        $kitchen = $this->category('Kitchen', 1);
        wp_set_object_terms($this->lamp, [$lamps], ProductCategoryTaxonomy::NAME);
        wp_set_object_terms($mug, [$kitchen], ProductCategoryTaxonomy::NAME);
        wp_set_current_user(0);

        $shop = $this->shop('<!-- wp:orillacart/products /-->');
        self::assertStringContainsString('Brass lamp', $shop);
        self::assertStringContainsString('Mug', $shop);
        self::assertStringNotContainsString('Secret', $shop, 'drafts are not for sale');
        self::assertMatchesRegularExpression('#<del[^>]*>40\.00 [A-Z]{3}</del> <ins[^>]*>30\.00 [A-Z]{3}</ins>#', $shop, 'the sale price, with the regular one struck through');
        self::assertStringContainsString('name="product_id" value="' . $this->lamp . '"', $shop, 'a product without choices goes in the cart from the shop');
        self::assertStringNotContainsString('name="product_id" value="' . $mug . '"', $shop, 'one with choices is chosen on its page');
        self::assertLessThan(strpos($shop, '>Lamps<'), strpos($shop, '>Kitchen<'), 'categories by their Order field');

        $_GET['category'] = 'kitchen';
        $kitchenShop = $this->shop('<!-- wp:orillacart/products /-->');
        self::assertStringContainsString('Mug', $kitchenShop);
        self::assertStringNotContainsString('Brass lamp', $kitchenShop);
        unset($draft);
    }

    public function testAnOptionCanAddAPercentageOfThePrice(): void
    {
        $this->actAs('administrator');
        $frame = $this->product('Frame', ['price' => '80', 'stock_mode' => 'always_available', 'attributes' => [
            ['name' => 'Wood', 'options' => [['name' => 'Oak', 'adjustment' => '15', 'adjustment_kind' => 'percent'], ['name' => 'Pine']]],
        ]]);
        $options = $this->data($this->request('GET', "/products/{$frame}"))['attributes'];
        self::assertIsArray($options);
        self::assertIsArray($options[0]);
        self::assertIsArray($options[0]['options']);
        self::assertIsArray($options[0]['options'][0]);
        self::assertSame(['15', 'percent'], [$options[0]['options'][0]['adjustment'], $options[0]['options'][0]['adjustment_kind']]);
        $oak = $options[0]['options'][0]['id'];
        self::assertSame(422, $this->request('PUT', "/products/{$frame}", ['price' => '80', 'attributes' => [
            ['name' => 'Wood', 'options' => [['name' => 'Oak', 'adjustment' => '-150', 'adjustment_kind' => 'percent']]],
        ]] + $this->loaded($frame), nonce: true)->get_status(), 'takes off more than the price');
        wp_set_current_user(0);

        self::assertStringContainsString('Oak (+15%)', $this->productPage($frame, ''));
        $added = $this->request('POST', '/cart/items', ['product_id' => $frame, 'option_ids' => [$oak], 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $this->keepCookie($added);
        self::assertSame('92', $this->data($this->request('GET', '/cart'))['subtotal']);
    }

    public function testAnOutOfStockProductOnBackorderSaysSoAndAVariationMayDifferFromItsProduct(): void
    {
        $this->actAs('administrator');
        $stockroom = $this->data($this->request('POST', '/stockrooms', ['name' => 'Sofia'], nonce: true))['id'];
        self::assertIsInt($stockroom);
        $guide = $this->product('Field guide', ['price' => '10', 'backorders' => 'notify']);
        $this->setStock('product', $guide, [$stockroom => 0]);
        self::assertSame('notify', $this->data($this->request('GET', "/products/{$guide}"))['backorders']);

        $hoodie = $this->product('Hoodie', ['price' => '40', 'backorders' => 'notify', 'attributes' => [['name' => 'Size', 'options' => [['name' => 'S'], ['name' => 'M']]]]]);
        $offered = $this->data($this->request('GET', "/products/{$hoodie}"))['offered'];
        self::assertIsArray($offered);
        self::assertIsArray($offered[0]);
        self::assertIsArray($offered[0]['options']);
        $sizes = array_column($offered[0]['options'], 'id');
        $small = $this->data($this->request('POST', "/products/{$hoodie}/variations", ['option_ids' => [$sizes[0]], 'price' => '40', 'backorders' => 'no'], nonce: true))['id'];
        $medium = $this->data($this->request('POST', "/products/{$hoodie}/variations", ['option_ids' => [$sizes[1]], 'price' => '40'], nonce: true))['id'];
        self::assertIsInt($small);
        self::assertIsInt($medium);
        foreach ([$small, $medium] as $variation) {
            $this->setStock('variation', $variation, [$stockroom => 0]);
        }
        wp_set_current_user(0);

        self::assertStringContainsString('On backorder', $this->productPage($guide, ''));
        $page = $this->productPage($hoodie, '');
        self::assertMatchesRegularExpression('/&quot;id&quot;:' . $small . ',[^}]*&quot;for_sale&quot;:false/', $page, 'S stops selling');
        self::assertMatchesRegularExpression('/&quot;id&quot;:' . $medium . ',[^}]*&quot;for_sale&quot;:true,&quot;available&quot;:null,&quot;on_backorder&quot;:true/', $page, 'M follows the product');

        $added = $this->request('POST', '/cart/items', ['product_id' => $guide, 'quantity' => 2], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $this->keepCookie($added);
        self::assertStringContainsString('2 on backorder', do_blocks('<!-- wp:orillacart/cart /-->'));
    }

    public function testShoppersSortByPriceAndTheShopsOrderAndTheBlockCanShowOnlyFeaturedOrSaleProducts(): void
    {
        $this->actAs('administrator');
        // The lamp costs 30 (on sale from 40); the vase 35; the cup 20, featured; the shirt from 25 (its variations).
        $vase = $this->product('Vase', ['price' => '35', 'stock_mode' => 'always_available']);
        $cup = $this->product('Cup', ['price' => '20', 'stock_mode' => 'always_available', 'featured' => true]);
        $shirt = $this->product('Shirt', ['price' => '99', 'attributes' => [['name' => 'Size', 'options' => [['name' => 'S'], ['name' => 'L']]]]]);
        $offered = $this->data($this->request('GET', "/products/{$shirt}"))['offered'] ?? null;
        self::assertIsArray($offered);
        self::assertIsArray($offered[0]);
        $options = $offered[0]['options'];
        self::assertIsArray($options);
        foreach ($options as $index => $option) {
            self::assertIsArray($option);
            $this->request('POST', "/products/{$shirt}/variations", ['option_ids' => [$option['id']], 'price' => $index === 0 ? '25' : '45', 'stock_mode' => 'always_available'], nonce: true);
        }
        wp_update_post(['ID' => $vase, 'menu_order' => 1]);
        wp_update_post(['ID' => $cup, 'menu_order' => 2]);
        wp_update_post(['ID' => $this->lamp, 'menu_order' => 3]);
        wp_update_post(['ID' => $shirt, 'menu_order' => 4]);
        wp_set_current_user(0);

        $names = static function (string $html): array {
            preg_match_all('#class="orillacart-product-title"><a [^>]+>([^<]+)<#', $html, $found);

            return $found[1];
        };
        $_GET = ['sort' => 'price_asc'];
        self::assertSame(['Cup', 'Shirt', 'Brass lamp', 'Vase'], $names($this->shop('<!-- wp:orillacart/products /-->')), 'today\'s price: the sale and the lowest variation count');
        $_GET = ['sort' => 'price_desc'];
        self::assertSame(['Shirt', 'Vase', 'Brass lamp', 'Cup'], $names($this->shop('<!-- wp:orillacart/products /-->')), 'the dearest first: the shirt goes up to 45');
        $_GET = [];
        self::assertSame(['Vase', 'Cup', 'Brass lamp', 'Shirt'], $names($this->shop('<!-- wp:orillacart/products /-->')), 'the shop\'s own order first');
        self::assertSame(['Cup'], $names($this->shop('<!-- wp:orillacart/products {"featured":true} /-->')));
        self::assertSame(['Brass lamp'], $names($this->shop('<!-- wp:orillacart/products {"onSale":true} /-->')));
    }

    public function testAProductPageOffersItsChoicesAndAddsToTheCart(): void
    {
        $this->actAs('administrator');
        $shirt = $this->product('Shirt', ['price' => '20', 'stock_mode' => 'always_available', 'attributes' => [
            ['name' => 'Size', 'required' => true, 'options' => [['name' => 'S'], ['name' => 'XL', 'adjustment' => '2.5']]],
        ]]);
        wp_set_current_user(0);

        $html = $this->productPage($shirt, '<p>Soft cotton.</p>');
        self::assertStringContainsString('<p>Soft cotton.</p>', $html, 'the description stays');
        self::assertStringContainsString('20.00', $html);
        self::assertMatchesRegularExpression('#<input type="radio" name="option_ids\[\d+\]"[^>]+required#', $html, 'a few options are seen at once');
        self::assertStringContainsString('XL (+2.50', $html, 'options show what they add to the price');
        self::assertStringContainsString('data-cart-url="' . get_permalink((int) $this->pages()['cart']) . '"', $html);

        // Without a cart page nothing can be bought.
        update_option(OptionShopPagesRepository::OPTION, ['cart' => null] + $this->pages());
        self::assertStringNotContainsString('data-orillacart-add-to-cart', $this->productPage($shirt, ''));
    }

    public function testTheCheckoutSummaryOffersRatesForThePostcodeOnTheForm(): void
    {
        $this->actAs('administrator');
        $sofia = $this->request('POST', '/carriers', ['name' => 'City courier', 'rates' => [['name' => 'Sofia only', 'price' => '2', 'regions' => ['BG'], 'postcodes' => ['1000-1999']]]], nonce: true);
        self::assertSame(201, $sofia->get_status(), (string) wp_json_encode($sofia->get_data()));
        wp_set_current_user(0);
        $this->keepCookie($this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 1], nonce: true));

        $_GET = ['billing_country' => 'BG', 'billing_postcode' => '1404'];
        self::assertStringContainsString('Sofia only', do_blocks('<!-- wp:orillacart/checkout /-->'));
        $_GET = ['billing_country' => 'BG', 'billing_postcode' => '1404', 'shipping_country' => 'BG', 'shipping_postcode' => '4000'];
        self::assertStringNotContainsString('Sofia only', do_blocks('<!-- wp:orillacart/checkout /-->'), 'the shipping address counts');
    }

    public function testTheCheckoutStartsWithTheCustomersSavedAddressNameAndAll(): void
    {
        $this->actAs(WordPressAccounts::ROLE);
        $saved = $this->request('POST', '/account/addresses', ['address' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'], 'billing' => true, 'shipping' => true], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        $this->keepCookie($this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 1], nonce: true));

        $checkout = do_blocks('<!-- wp:orillacart/checkout /-->');
        self::assertMatchesRegularExpression('#name="billing.first_name"[^>]*value="Ada"#', $checkout);
        self::assertMatchesRegularExpression('#name="billing.last_name"[^>]*value="Lovelace"#', $checkout);
        self::assertMatchesRegularExpression('#name="billing.street"[^>]*value="1 Vitosha Blvd"#', $checkout);

        $_GET = ['section' => 'addresses'];
        self::assertMatchesRegularExpression('#name="address-[a-z0-9]+\.first_name"[^>]*value="Ada"#', do_blocks('<!-- wp:orillacart/account /-->'), 'the address book\'s form');
        $_GET = [];
    }

    /** Also run alone by bin/test-clean-site on the oldest supported WordPress. */
    public function testATestCustomerOrdersTheProductShownOnThePage(): void
    {
        $this->actAs('administrator');
        $email = 'shopper-' . bin2hex(random_bytes(5)) . '@example.com';
        $made = $this->request('POST', '/customers', ['email' => $email, 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'test' => true], nonce: true);
        self::assertSame(201, $made->get_status(), 'create a test customer');
        $customer = $this->data($made)['id'];
        self::assertIsInt($customer);
        wp_set_current_user($customer);

        $page = $this->productPage($this->lamp, '');
        self::assertStringContainsString('data-orillacart-add-to-cart', $page, 'show the buying form');
        self::assertStringContainsString('name="product_id" value="' . $this->lamp . '"', $page, 'show the lamp');
        $added = $this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), 'add the lamp');
        $this->keepCookie($added);
        self::assertStringContainsString('Brass lamp', do_blocks('<!-- wp:orillacart/cart /-->'), 'show the lamp in the cart');

        $requests = did_filter('pre_http_request');
        $noRequests = static fn(): \WP_Error => new \WP_Error('unexpected_request', 'HTTP blocked during checkout');
        add_filter('pre_http_request', $noRequests);
        try {
            $placed = $this->request('POST', '/checkout', [
                'email' => $email,
                'billing' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
                'shipping_option' => 'rate:' . $this->rate,
                'payment' => 'bank_transfer',
            ], nonce: true);
            self::assertSame(201, $placed->get_status(), 'place the order by bank transfer');
            self::assertSame([], $this->sentMail(), 'the test order sends no mail');
            self::assertSame($requests, did_filter('pre_http_request'), 'a bank transfer makes no HTTP requests');
        } finally {
            remove_filter('pre_http_request', $noRequests);
        }

        $number = $this->data($placed)['number'];
        self::assertIsInt($number);
        $this->actAs('administrator');
        self::assertTrue($this->data($this->request('GET', "/orders/{$number}"))['test'], 'the order is marked as a test');
    }

    public function testACustomersOrderInTheAccountShowsWhatItsReceiptDoes(): void
    {
        $this->actAs('administrator');
        $stored = get_option('orillacart_settings');
        $settings = $this->data($this->request('GET', '/settings'));
        self::assertSame(200, $this->request('PUT', '/settings', ['currency' => $settings['currency'], 'fewer_decimals' => null, 'weight_unit' => $settings['weight_unit'], 'dimension_unit' => $settings['dimension_unit'], 'return_days' => 30], nonce: true)->get_status());
        try {
            $customer = $this->actAs(WordPressAccounts::ROLE);
            $this->keepCookie($this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 1], nonce: true));
            $placed = $this->request('POST', '/checkout', [
                'email' => 'ada@example.com',
                'billing' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
                'shipping_option' => 'rate:' . $this->rate,
                'payment' => 'bank_transfer',
            ], nonce: true);
            self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
            $number = $this->data($placed)['number'];
            self::assertIsInt($number);
            $this->actAs('administrator');
            self::assertSame(200, $this->request('POST', "/orders/{$number}/paid", ['note' => 'The transfer came.'], nonce: true)->get_status());
            self::assertSame(200, $this->request('PUT', "/orders/{$number}/status", ['status' => 'shipped'], nonce: true)->get_status());

            wp_set_current_user($customer);
            $_GET = ['order' => (string) $number];
            $account = do_blocks('<!-- wp:orillacart/account /-->');
            self::assertStringContainsString("Order #{$number}", $account);
            self::assertStringContainsString('Brass lamp', $account);
            self::assertStringNotContainsString('Thank you for your order', $account, 'it was placed before');
            self::assertStringContainsString("data-orillacart-return=\"kept-{$number}\"", $account, 'sending items back is asked for here too');
            self::assertStringNotContainsString('data-orillacart-pay-now', $account, 'paid');
        } finally {
            update_option('orillacart_settings', $stored);
        }
    }

    public function testAVisitorSeesTheCartChecksOutAndGetsTheReceiptOnTheCheckoutPage(): void
    {
        $added = $this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 2], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $this->keepCookie($added);

        $cart = do_blocks('<!-- wp:orillacart/cart /-->');
        self::assertStringContainsString('Brass lamp', $cart);
        self::assertStringContainsString('value="2"', $cart);
        self::assertStringContainsString('60.00', $cart);
        self::assertStringContainsString('href="' . get_permalink((int) $this->pages()['checkout']) . '"', $cart);
        self::assertStringContainsString('>2<', do_blocks('<!-- wp:orillacart/mini-cart /-->'));
        $panel = do_blocks('<!-- wp:orillacart/mini-cart {"showButtons":true} /-->');
        self::assertStringContainsString('2 items in cart.', $panel);
        self::assertMatchesRegularExpression('#<p[^>]+data-orillacart-cart-empty hidden>#', $panel, 'the empty message waits, hidden');
        self::assertStringContainsString('href="' . get_permalink((int) $this->pages()['checkout']) . '"', $panel);

        $_GET = ['billing_country' => 'BG'];
        $slot = static function (): void {
            echo '<p class="test-slot">Free gift wrapping</p>';
        };
        $extensions = self::kernel()->container()->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $extensions);
        $cart = $extensions->shopperCart();
        $counts = static function () use ($cart): void {
            echo '<p class="test-cart">', $cart->isHere() ? 'may change' : 'only read', ', ', $cart->show()->items, ' of ', $cart->show()->lines[0]->productId, '</p>';
        };
        add_action('orillacart_checkout_before_place_order', $slot);
        add_action('orillacart_checkout_before_place_order', $counts);
        try {
            $checkout = do_blocks('<!-- wp:orillacart/checkout /-->');
        } finally {
            remove_action('orillacart_checkout_before_place_order', $slot);
            remove_action('orillacart_checkout_before_place_order', $counts);
        }
        self::assertStringContainsString('<p class="test-cart">only read, 2 of ' . $this->lamp . '</p>', $checkout, 'PLAN 1521: the shopper\'s cart, for what an add-on prints there');
        try {
            $cart->show();
            self::fail('No cart where no page of the cart or the checkout is drawn.');
        } catch (\LogicException) {
        }
        self::assertStringContainsString('<p class="test-slot">Free gift wrapping</p>', $checkout, 'what an add-on prints in a slot');
        self::assertMatchesRegularExpression('#<textarea id="orillacart-field-gift_note" name="fields.gift_note"[^>]*>#', $checkout, 'the add-on\'s question');
        self::assertStringContainsString('We print it on a card.', $checkout);
        self::assertStringContainsString('value="rate:' . $this->rate . '" checked', $checkout, 'the one way to ship is chosen');
        self::assertStringContainsString('65.00', $checkout, 'items and shipping');
        self::assertStringContainsString('value="bank_transfer"', $checkout);

        $placed = $this->request('POST', '/checkout', [
            'email' => 'ada@example.com',
            'billing' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
            'shipping_option' => 'rate:' . $this->rate,
            'payment' => 'bank_transfer',
            'fields' => ['gift_note' => 'Happy birthday, Grace!'],
        ], nonce: true);
        self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
        $order = $this->data($placed);
        self::assertIsString($order['receipt_url']);
        parse_str((string) parse_url($order['receipt_url'], \PHP_URL_QUERY), $query);
        self::assertIsString($query['orillacart_order'] ?? null);
        self::assertSame(add_query_arg('orillacart_order', $query['orillacart_order'], (string) get_permalink((int) $this->pages()['checkout'])), $order['receipt_url']);

        $_GET = ['orillacart_order' => $query['orillacart_order']];
        $receipt = do_blocks('<!-- wp:orillacart/checkout /-->');
        self::assertStringContainsString('Thank you for your order', $receipt);
        self::assertStringContainsString('IBAN BG00 TEST', $receipt, 'how to pay, while the order waits for the money');
        self::assertStringContainsString('Bulgaria', $receipt, 'countries by name');
        self::assertStringContainsString('<dt>Gift note</dt><dd>Happy birthday, Grace!</dd>', $receipt, 'the answer, with its question');
        self::assertStringContainsString('1000 Sofia<br>', $receipt, 'the address in its country\'s layout');

        // As the owner arranged it: what they left out is out, and their words stand where they put them.
        $arranged = do_blocks('<!-- wp:orillacart/checkout --><!-- wp:orillacart/checkout-form /--><!-- wp:orillacart/order --><!-- wp:orillacart/order-items /--><!-- wp:paragraph --><p>We write as it leaves.</p><!-- /wp:paragraph --><!-- wp:orillacart/order-facts /--><!-- /wp:orillacart/order --><!-- /wp:orillacart/checkout -->');
        self::assertMatchesRegularExpression('#Brass lamp.*We write as it leaves\..*orillacart-receipt__facts#s', $arranged);
        self::assertStringNotContainsString('Order these again', $arranged);
        self::assertStringNotContainsString('data-orillacart-checkout', $arranged, 'the form is not on the page of an order');
        self::assertSame('', do_blocks('<!-- wp:orillacart/order --><!-- wp:orillacart/order-items /--><!-- /wp:orillacart/order --><!-- wp:orillacart/order-facts /-->'), 'nothing outside the checkout or the account');
        self::assertStringContainsString('An example product', do_blocks('<!-- wp:orillacart/order-items {"preview":true} /-->'), 'the editor\'s example');

        // Opened, the link's token goes to a cookie and the address says it is kept there (KeptTokens).
        $_GET = ['orillacart_order' => 'kept'];
        $_COOKIE['orillacart_receipt'] = $query['orillacart_order'];
        $kept = do_blocks('<!-- wp:orillacart/checkout /-->');
        self::assertStringContainsString('Thank you for your order', $kept);
        // Its forms name the order; the token stays in the cookies, where the page's scripts cannot read it.
        $handle = 'kept-' . strtok($query['orillacart_order'], '-');
        self::assertStringContainsString('data-orillacart-reorder="' . $handle . '"', $kept);
        self::assertStringNotContainsString($query['orillacart_order'], $kept);
        self::assertSame(410, $this->request('POST', "/receipts/{$handle}/reorder", [], nonce: true)->get_status(), 'no token kept for the actions');
        $_COOKIE[ReceiptHandles::COOKIE] = $query['orillacart_order'];
        // Reordered in a browser of its own: the cart the visitor ordered from stays empty.
        $ordered = $_COOKIE[CartCookie::NAME] ?? null;
        unset($_COOKIE[CartCookie::NAME]);
        self::assertSame(200, $this->request('POST', "/receipts/{$handle}/reorder", [], nonce: true)->get_status());
        if ($ordered === null) {
            unset($_COOKIE[CartCookie::NAME]);
        } else {
            $_COOKIE[CartCookie::NAME] = $ordered;
        }
        unset($_COOKIE['orillacart_receipt'], $_COOKIE[ReceiptHandles::COOKIE]);
        self::assertStringContainsString('open the link in your email again', do_blocks('<!-- wp:orillacart/checkout /-->'), 'kept for an hour');

        // A link the shop made long ago: the page offers a new one, which goes to the order's email.
        $signatures = SiteSignatures::create();
        $number = (int) strtok($query['orillacart_order'], '-');
        $old = "{$number}-1-" . $signatures->sign('receipt', "{$number}-1");
        $_GET = ['orillacart_order' => $old];
        $expired = do_blocks('<!-- wp:orillacart/checkout /-->');
        self::assertStringContainsString('This link to your order has expired.', $expired);
        self::assertStringNotContainsString('Happy birthday', $expired);
        $asked = $this->request('POST', '/receipts/link', ['receipt' => $old], nonce: true);
        self::assertSame(202, $asked->get_status(), (string) wp_json_encode($asked->get_data()));
        $this->request('POST', '/receipts/link', ['receipt' => '1-1-' . str_repeat('0', 32)], nonce: true);
        $links = array_values(array_filter($this->sentMail(), static fn(array $mail): bool => str_contains($mail['subject'], 'The link to your order')));
        self::assertSame(['ada@example.com'], array_column($links, 'to'), 'one, to the order\'s email');

        $_GET = ['orillacart_order' => '1-1-' . str_repeat('0', 32)];
        self::assertStringContainsString('There is no order at this address.', do_blocks('<!-- wp:orillacart/checkout /-->'));
        $_GET = [];
        self::assertStringContainsString('The cart is empty.', do_blocks('<!-- wp:orillacart/checkout /-->'));
        self::assertMatchesRegularExpression('#<div[^>]+data-orillacart-cart-full hidden>#', do_blocks('<!-- wp:orillacart/mini-cart {"showButtons":true} /-->'));

        // The withdrawal page. A plain visit declares by the order's number and email; opened from the link emailed to the order's
        // address (KeptTokens), its form names the order and the token stays in the cookies.
        $withdrawals = self::kernel()->container()->get(WithdrawalRequests::class);
        self::assertInstanceOf(WithdrawalRequests::class, $withdrawals);
        $link = $withdrawals->token($number, 'ada@example.com', time());
        $plain = do_blocks('<!-- wp:orillacart/withdrawal /-->');
        self::assertStringContainsString('data-orillacart-withdrawal-declare', $plain);
        self::assertStringNotContainsString('This page was open for too long', $plain, 'a plain visit followed no link');
        $_GET = ['orillacart_withdrawal' => 'kept'];
        self::assertStringContainsString('This page was open for too long', do_blocks('<!-- wp:orillacart/withdrawal /-->'), 'kept for an hour');
        $_COOKIE['orillacart_withdrawal'] = $link;
        $opened = do_blocks('<!-- wp:orillacart/withdrawal /-->');
        self::assertStringContainsString('data-orillacart-withdrawal="kept-' . $number . '"', $opened);
        self::assertStringNotContainsString($link, $opened, 'no script on the page reads the token');
        self::assertSame(410, $this->request('POST', '/withdrawals/orders', ['token' => "kept-{$number}"], nonce: true)->get_status(), 'no token kept for the actions');
        $_COOKIE[WithdrawalHandles::COOKIE] = $link;
        $found = $this->request('POST', '/withdrawals/orders', ['token' => "kept-{$number}"], nonce: true);
        self::assertSame(200, $found->get_status(), (string) wp_json_encode($found->get_data()));
        self::assertSame($number, $this->data($found)['number']);
        self::assertSame(410, $this->request('POST', '/withdrawals/orders', ['token' => 'kept-' . ($number + 1)], nonce: true)->get_status(), 'the page of another order');
        $withdrawn = $this->request('POST', '/withdrawals', ['token' => "kept-{$number}", 'name' => 'Ada Lovelace', 'confirmation_email' => 'ada@example.com'], nonce: true);
        self::assertSame(201, $withdrawn->get_status(), (string) wp_json_encode($withdrawn->get_data()));
        self::assertSame(200, $this->request('POST', '/withdrawals/orders', ['token' => $link], nonce: true)->get_status(), 'the token itself, as a client without the page sends it');
        unset($_COOKIE['orillacart_withdrawal'], $_COOKIE[WithdrawalHandles::COOKIE]);
        // Without a link, anyone declares in one step, answered the same for an order and for none.
        foreach ([$number, 987654321] as $declared) {
            $sent = $this->request('POST', '/withdrawals/declarations', ['number' => $declared, 'email' => 'ada@example.com', 'name' => 'Ada Lovelace'], nonce: true);
            self::assertSame(202, $sent->get_status(), (string) wp_json_encode($sent->get_data()));
            self::assertSame(['number', 'name', 'confirmation_email', 'part', 'declared_at'], array_keys($this->data($sent)));
        }
        // An order's page by its number is its logged-in customer's alone.
        $_GET = ['orillacart_withdrawal_order' => (string) $number];
        self::assertStringContainsString('data-orillacart-withdrawal-declare', do_blocks('<!-- wp:orillacart/withdrawal /-->'), 'a visitor sees no order');
        $_GET = [];
    }

    public function testVisitorsMakeAccountsUnlessTheShopMakesNone(): void
    {
        $page = do_blocks('<!-- wp:orillacart/account /-->');
        self::assertStringContainsString('id="orillacart-login"', $page, "WordPress's login form");
        self::assertStringContainsString('data-orillacart-register', $page);

        $asked = $this->request('POST', '/accounts', ['email' => 'grace@example.com', 'first_name' => 'Grace', 'last_name' => 'Hopper'], nonce: true);
        self::assertSame(202, $asked->get_status(), (string) wp_json_encode($asked->get_data()));
        self::assertFalse(get_user_by('email', 'grace@example.com'), 'not before the link');
        $mail = $this->sentMail();
        self::assertSame(1, preg_match('/\?orillacart_account=([a-f0-9]{64})/', $mail[0]['message'] ?? '', $link));
        $_GET = ['orillacart_account' => $link[1]];
        self::assertStringContainsString('data-orillacart-confirm', do_blocks('<!-- wp:orillacart/account /-->'), 'the link opens the form to choose the password');
        $_GET = [];

        $short = $this->request('POST', '/accounts/confirm', ['token' => $link[1], 'password' => 'short'], nonce: true);
        self::assertSame('orillacart_weak_password', $this->data($short)['code']);
        $made = $this->request('POST', '/accounts/confirm', ['token' => $link[1], 'password' => 'correct horse'], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        self::assertSame('grace@example.com', wp_get_current_user()->user_email, 'logged in to the new account');
        self::assertContains('orillacart_customer', wp_get_current_user()->roles);
        self::assertSame('orillacart_logged_in', $this->data($this->request('POST', '/accounts', ['email' => 'other@example.com', 'first_name' => 'A', 'last_name' => 'B'], nonce: true))['code']);

        $account = do_blocks('<!-- wp:orillacart/account /-->');
        self::assertStringContainsString('You have not ordered anything yet.', $account);
        $_GET = ['order' => '999999'];
        self::assertStringContainsString('There is no such order in your account.', do_blocks('<!-- wp:orillacart/account /-->'));

        wp_set_current_user(0);
        self::assertSame('orillacart_invalid_link', $this->data($this->request('POST', '/accounts/confirm', ['token' => $link[1], 'password' => 'correct horse'], nonce: true))['code'], 'a link works once');
        update_option(OptionCustomerSettingsRepository::OPTION, ['accounts' => 'disabled']);
        $_GET = [];
        self::assertStringNotContainsString('data-orillacart-register', do_blocks('<!-- wp:orillacart/account /-->'));
        self::assertSame('orillacart_accounts_disabled', $this->data($this->request('POST', '/accounts', ['email' => 'new@example.com', 'first_name' => 'A', 'last_name' => 'B'], nonce: true))['code']);
    }

    public function testTheShopsSettingsDecideHowPricesShowAndWhetherItSells(): void
    {
        $stored = get_option('orillacart_settings');
        try {
            $this->actAs('administrator');
            $settings = $this->data($this->request('GET', '/settings'));
            $saved = $this->request('PUT', '/settings', [
                'currency' => $settings['currency'], 'fewer_decimals' => null, 'weight_unit' => $settings['weight_unit'], 'dimension_unit' => $settings['dimension_unit'],
                'shop_country' => null, 'shop_state' => null, 'currency_sign' => '$', 'currency_position' => 'before', 'sell_to' => ['BG'],
            ], nonce: true);
            self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
            $mug = $this->product('Mug', ['price' => '9', 'stock_mode' => 'always_available', 'price_visibility' => 'hidden']);
            wp_set_current_user(0);

            $shop = $this->shop('<!-- wp:orillacart/products /-->');
            self::assertStringContainsString('<ins aria-label="Sale price">$30.00</ins>', $shop, 'the sign before the amount');
            self::assertStringContainsString('Ask us for the price', $shop);
            self::assertStringNotContainsString('name="product_id" value="' . $mug . '"', $shop, 'a hidden price is not sold');
            self::assertSame('orillacart_not_for_sale', $this->data($this->request('POST', '/cart/items', ['product_id' => $mug], nonce: true))['code']);

            $this->keepCookie($this->request('POST', '/cart/items', ['product_id' => $this->lamp], nonce: true));
            $_GET = ['billing_country' => 'BG'];
            $checkout = do_blocks('<!-- wp:orillacart/checkout /-->');
            self::assertSame(2, substr_count($checkout, '<option value="BG"'), 'billing and shipping: only the countries the shop sells to');
            self::assertStringNotContainsString('<option value="DE"', $checkout);

            $this->actAs('administrator');
            $this->request('PUT', '/settings', [
                'currency' => $settings['currency'], 'fewer_decimals' => null, 'weight_unit' => $settings['weight_unit'], 'dimension_unit' => $settings['dimension_unit'],
                'shop_country' => null, 'shop_state' => null, 'catalog_only' => true,
            ], nonce: true);
            wp_set_current_user(0);
            self::assertStringContainsString('The shop does not take orders online.', do_blocks('<!-- wp:orillacart/cart /-->'));
            self::assertSame('', do_blocks('<!-- wp:orillacart/mini-cart /-->'));
            self::assertStringNotContainsString('data-orillacart-add-to-cart', $this->shop('<!-- wp:orillacart/products /-->'));
            self::assertSame('orillacart_catalog_only', $this->data($this->request('POST', '/cart/items', ['product_id' => $this->lamp], nonce: true))['code']);
        } finally {
            update_option('orillacart_settings', $stored);
        }
    }

    public function testTheSessionGivesVisitorsANonceThatIsNeverCached(): void
    {
        $session = $this->request('GET', '/session');

        self::assertSame(200, $session->get_status());
        self::assertSame('no-store, private', $session->get_headers()['Cache-Control'] ?? null);
        $nonce = $this->data($session)['nonce'];
        self::assertIsString($nonce);
        self::assertNotFalse(wp_verify_nonce($nonce, 'wp_rest|site-' . get_current_blog_id()), 'made for this site: the sites of a subdirectory network share an origin');
        self::assertFalse(wp_verify_nonce($nonce, 'wp_rest|site-' . (get_current_blog_id() + 1)), 'no good at a sibling site');
        self::assertFalse(wp_verify_nonce($nonce, 'wp_rest'));
        self::assertSame(201, $this->request('POST', '/cart/items', ['product_id' => $this->lamp], nonce: $nonce)->get_status());
    }

    /**
     * @return array{shop: ?int, cart: ?int, checkout: ?int, account: ?int}
     */
    private function pages(): array
    {
        $stored = get_option(OptionShopPagesRepository::OPTION);
        self::assertIsArray($stored);
        $id = static fn(string $part): ?int => \is_int($stored[$part] ?? null) ? $stored[$part] : null;

        return ['shop' => $id('shop'), 'cart' => $id('cart'), 'checkout' => $id('checkout'), 'account' => $id('account')];
    }

    private function activate(): void
    {
        $lifecycle = self::kernel()->container()->get(PluginLifecycle::class);
        self::assertInstanceOf(PluginLifecycle::class, $lifecycle);
        $lifecycle->activate();
    }

    /**
     * The products block as a shopper sees it, once the search index caught up with the changes.
     */
    private function shop(string $block): string
    {
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work(['search'], 100, 'test')->count() > 0);

        return do_blocks($block);
    }

    /**
     * The product's content as its own page shows it.
     */
    private function productPage(int $id, string $content): string
    {
        global $wp_query, $wp_the_query, $post;
        $wp_query = new \WP_Query(['p' => $id, 'post_type' => ProductPostType::NAME]);
        $wp_the_query = $wp_query;
        $wp_query->the_post();
        try {
            $html = apply_filters('the_content', $content);
            self::assertIsString($html);

            return $html;
        } finally {
            wp_reset_postdata();
            $wp_query = $wp_the_query = new \WP_Query();
            $post = null;
        }
    }

    /**
     * @param array<string, mixed> $details
     */
    private function product(string $title, array $details, string $status = 'publish'): int
    {
        $id = $this->post(ProductPostType::NAME, $title, $status);
        $saved = $this->request('PUT', "/products/{$id}", $details, nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));

        return $id;
    }

    private function post(string $type, string $title, string $status = 'publish'): int
    {
        $id = wp_insert_post(['post_type' => $type, 'post_title' => $title, 'post_status' => $status]);
        self::assertIsInt($id);
        $this->posts[] = $id;

        return $id;
    }

    private function category(string $name, int $position): int
    {
        $term = wp_insert_term($name, ProductCategoryTaxonomy::NAME);
        self::assertIsArray($term);
        $this->terms[] = $term['term_id'];
        update_term_meta($term['term_id'], CategoryOrder::META, $position);

        return $term['term_id'];
    }

    private function keepCookie(\WP_REST_Response $response): void
    {
        $header = $response->get_headers()['Set-Cookie'] ?? '';
        self::assertIsString($header);
        $_COOKIE[CartCookie::NAME] = substr($header, \strlen(CartCookie::NAME) + 1, 64);
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        foreach (['pending_accounts', 'invoices', 'refunds', 'jobs', 'failed_jobs', 'search_values', 'search_variants', 'search_documents', 'download_grants', 'payments', 'payment_methods', 'order_notes', 'order_lines', 'orders', 'cart_lines', 'carts', 'shipping_rates', 'carriers', 'stock_levels', 'stockrooms', 'variations', 'products'] as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
        }
    }
}

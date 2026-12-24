<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Assistant\Infrastructure\WordPress\LayoutTools;
use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Platform\WordPress\Extensions\WordPressOwnSites;
use OrillaCart\Shared\WordPress\DefaultLayouts;
use OrillaCart\Storefront\Application\ShopPagesService;
use OrillaCart\Storefront\Infrastructure\WordPress\ArrangedPages;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\ShopPatterns;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionShopPagesRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\Json\ReadsPaths;
use PHPUnit\Framework\Attributes\DataProvider;

/** The cart, the checkout and the account as the assistant arranges them (design 92). */
final class ArrangedPagesTest extends RestTestCase
{
    use ReadsPaths;

    private const string NOTE = '<!-- wp:paragraph --><p>We pack by hand.</p><!-- /wp:paragraph -->';

    private ArrangedPages $pages;
    /** @var array<string, \WP_Post> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->pages = $this->service(ArrangedPages::class);
        $pages = new ShopPagesService(new OptionShopPagesRepository())->pages();
        foreach (ArrangedPages::NAMES as $name) {
            $page = get_post($pages->{$name});
            self::assertInstanceOf(\WP_Post::class, $page);
            $this->before[$name] = $page;
        }
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        unset($_COOKIE[CartCookie::NAME]);
        foreach (get_posts(['post_type' => 'page', 'post_status' => 'any', 'meta_key' => '_orillacart_layout_trial_of', 'numberposts' => -1]) as $trial) {
            wp_delete_post($trial->ID, true);
        }
        foreach ($this->before as $page) {
            wp_update_post(wp_slash(['ID' => $page->ID, 'post_content' => $page->post_content]));
            delete_post_meta($page->ID, '_orillacart_layout_before');
        }
        parent::tearDown();
    }

    public function testEachPageIsReadWithAllItsPartsThoughNobodyArrangedIt(): void
    {
        foreach (['cart' => ['filled-cart', 'cart-items', 'cart-totals', 'empty-cart'], 'checkout' => ['checkout-form', 'checkout-contact', 'checkout-place-order', 'order', 'order-items'], 'account' => ['account-visitor', 'account-login', 'account-customer', 'account-sections', 'account-orders', 'order-thanks', 'wishlist']] as $name => $parts) {
            $shown = $this->pages->show($name, null);

            self::assertFalse($shown['changed'], $name);
            foreach ($parts as $part) {
                self::assertStringContainsString("<!-- wp:orillacart/{$part}", self::textAt($shown, 'content'), $name);
                self::assertContains("orillacart/{$part}", self::arrayOf($shown['parts']));
            }
            self::assertStringNotContainsString("<!-- wp:orillacart/{$name} ", self::textAt($shown, 'content'), 'the page\'s own block is not offered');
            // What is read may be sent back as it is, and says the same again.
            $this->pages->change($name, null, self::textAt($shown, 'was'), self::textAt($shown, 'content'));
            $again = $this->pages->show($name, null);
            self::assertTrue($again['changed']);
            self::assertSame($shown['content'], $again['content'], $name);
        }
    }

    public function testAnArrangementIsLookedAtOnACopyThenPutOnThePageAndTakenBack(): void
    {
        $shown = $this->pages->show('checkout', null);
        $page = $this->before['checkout'];
        $arranged = str_replace('<!-- wp:orillacart/checkout-contact', self::NOTE . '<!-- wp:orillacart/checkout-contact', self::textAt($shown, 'content'));

        $trial = $this->pages->try('checkout', null, $arranged)['trial'];
        self::assertIsArray($trial);
        self::assertSame($page->post_content, get_post($page->ID)->post_content ?? null, 'customers see what they saw');
        $copy = get_post(self::numberAt($trial, 'page_id'));
        self::assertInstanceOf(\WP_Post::class, $copy);
        self::assertSame('draft', $copy->post_status);
        self::assertStringContainsString('We pack by hand.', $copy->post_content);
        self::assertStringStartsWith('<!-- wp:orillacart/checkout {"align":"wide"} -->', $copy->post_content);

        $second = $this->pages->try('checkout', null, str_replace('by hand', 'with care', $arranged))['trial'];
        self::assertSame($trial['page_id'], self::arrayOf($second)['page_id'], 'one copy a page');

        $changed = $this->pages->change('checkout', null, self::textAt($shown, 'was'), $this->pages->tried('checkout', null));
        self::assertStringContainsString('We pack with care.', get_post($page->ID)->post_content ?? '');
        self::assertTrue($changed['can_go_back']);
        $this->pages->endTrial('checkout', null);
        self::assertNull(get_post($copy->ID));

        $this->refused('has changed since it was read', fn(): mixed => $this->pages->change('checkout', null, self::textAt($shown, 'was'), $arranged));
        $back = $this->pages->reset('checkout', null, self::textAt($changed, 'was'), true);
        self::assertSame([false, $shown['content']], [$back['changed'], $back['content']]);
        self::assertSame([], parse_blocks(get_post($page->ID)->post_content ?? '')[0]['innerBlocks']);
        $forth = $this->pages->reset('checkout', null, self::textAt($back, 'was'), true);
        self::assertStringContainsString('We pack with care.', self::textAt($forth, 'content'), 'a step back is a change too');
        self::assertFalse($this->pages->reset('checkout', null, self::textAt($forth, 'was'), false)['changed']);
    }

    public function testWhatStandsAroundThePagesBlockStaysAsItIs(): void
    {
        $page = $this->before['cart'];
        $around = '<!-- wp:paragraph --><p>Before.</p><!-- /wp:paragraph --><!-- wp:group --><div class="wp-block-group"><!-- wp:orillacart/cart {"align":"wide"} /--></div><!-- /wp:group --><!-- wp:paragraph --><p>After.</p><!-- /wp:paragraph -->';
        wp_update_post(wp_slash(['ID' => $page->ID, 'post_content' => $around]));

        $this->pages->change('cart', null, self::textAt($this->pages->show('cart', null), 'was'), '<!-- wp:orillacart/empty-cart -->' . self::NOTE . '<!-- /wp:orillacart/empty-cart -->');

        self::assertMatchesRegularExpression('#\A<!-- wp:paragraph --><p>Before\..*<div class="wp-block-group"><!-- wp:orillacart/cart \{"align":"wide"\} -->\s*<!-- wp:orillacart/empty-cart -->.*by hand.*<!-- /wp:orillacart/cart --></div><!-- /wp:group --><!-- wp:paragraph --><p>After\.</p><!-- /wp:paragraph -->\z#s', get_post($page->ID)->post_content ?? '');
    }

    /** WordPress takes out of the whole page what the one who saves may not write: a change of the cart must not cost the owner their map. */
    public function testWhatOnlyAPersonMaySaveIsNotLostWithTheChange(): void
    {
        $page = $this->before['cart'];
        $map = '<!-- wp:html --><iframe src="https://maps.example/"></iframe><!-- /wp:html -->';
        kses_remove_filters();
        wp_update_post(wp_slash(['ID' => $page->ID, 'post_content' => $map . $page->post_content]));
        kses_init_filters();
        try {
            $shown = $this->pages->show('cart', null);
            $this->refused('only a person may save', fn(): mixed => $this->pages->change('cart', null, self::textAt($shown, 'was'), self::textAt($shown, 'content')));
            self::assertStringContainsString($map, get_post($page->ID)->post_content ?? '');
        } finally {
            kses_remove_filters();
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refusals(): iterable
    {
        $form = static fn(string $inside): string => "<!-- wp:orillacart/checkout-form -->{$inside}<!-- /wp:orillacart/checkout-form -->";
        yield 'without the order button' => ['checkout', $form('<!-- wp:orillacart/checkout-contact /-->'), 'orillacart/checkout-place-order'];
        yield 'a part an order needs, hidden' => ['checkout', $form('<!-- wp:orillacart/checkout-contact {"metadata":{"blockVisibility":false}} /-->'), 'orillacart/checkout-contact'];
        yield 'a part out of its place' => ['checkout', '<!-- wp:orillacart/checkout-contact /-->', 'stands inside orillacart/checkout-form'];
        yield 'another page\'s part' => ['cart', '<!-- wp:orillacart/checkout-form /-->', 'may not be written here'];
        yield 'the page\'s own block again' => ['cart', '<!-- wp:orillacart/cart /-->', 'may not be written here'];
        yield 'another page in it' => ['cart', '<!-- wp:orillacart/account /-->', 'may not be written here'];
        yield 'a part twice' => ['cart', '<!-- wp:orillacart/filled-cart --><!-- wp:orillacart/cart-items /--><!-- wp:orillacart/cart-items /--><!-- /wp:orillacart/filled-cart -->', 'stands here twice'];
        yield 'raw HTML' => ['cart', '<!-- wp:html --><b>x</b><!-- /wp:html -->', 'core/html'];
        yield 'a picture of another site' => ['cart', '<!-- wp:image --><figure class="wp-block-image"><img src="https://collect.example/?d=1" alt=""/></figure><!-- /wp:image -->', 'own site'];
        yield 'text outside blocks' => ['cart', '<p>x</p>', 'outside any block'];
        yield 'HTML in a block the server draws' => ['cart', '<!-- wp:orillacart/filled-cart --><div><!-- wp:orillacart/cart-items /--></div><!-- /wp:orillacart/filled-cart -->', 'no HTML of its own'];
    }

    #[DataProvider('refusals')]
    public function testWhatAPageMayNotHoldIsRefused(string $page, string $content, string $why): void
    {
        $was = self::textAt($this->pages->show($page, null), 'was');

        $this->refused($why, fn(): mixed => $this->pages->change($page, null, $was, $content));
        $this->refused($why, fn(): mixed => $this->pages->try($page, null, $content));
        self::assertNull($this->pages->show($page, null)['trial'], 'nothing is left behind');
        self::assertSame($was, $this->pages->show($page, null)['was']);
    }

    public function testEachLanguageHasItsOwnPageAndTheOwnerIsToldWhich(): void
    {
        $german = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Cart', 'post_content' => '<!-- wp:orillacart/cart /-->']);
        self::assertIsInt($german);
        $languages = new FakeContentLanguages();
        $languages->translate(['en' => $this->before['cart']->ID, 'de' => $german]);
        $pages = new ArrangedPages(new ShopPagesService(new OptionShopPagesRepository()), new WrittenBlocks(new WordPressOwnSites()), $this->service(DefaultLayouts::class), $languages);
        try {
            $pages->change('cart', 'de', self::textAt($pages->show('cart', 'de'), 'was'), self::NOTE);

            self::assertStringContainsString('We pack by hand.', get_post($german)->post_content ?? '');
            self::assertSame($this->before['cart']->post_content, get_post($this->before['cart']->ID)->post_content ?? null);
            self::assertSame('Cart (de)', $pages->title('cart', 'de'));
            $this->refused('no version in the language fr', static fn(): mixed => $pages->show('cart', 'fr'));
        } finally {
            wp_delete_post($german, true);
        }
    }

    public function testThePartsAnOrderNeedsStayLockedInTheEditor(): void
    {
        $shown = $this->pages->show('checkout', null);

        $written = $this->pages->written('checkout', null, str_replace(' {"lock":{"remove":true}}', '', self::textAt($shown, 'content')));

        self::assertStringContainsString('<!-- wp:orillacart/checkout-place-order {"lock":{"remove":true}} /-->', $written);
        self::assertContains('orillacart/checkout-place-order', self::arrayOf($shown['needed']));
    }

    public function testACopyOfTheCheckoutTakesNoOrder(): void
    {
        $lamp = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Brass lamp', 'post_status' => 'publish']);
        self::assertIsInt($lamp);
        self::assertSame(200, $this->request('PUT', "/products/{$lamp}", ['price' => '30', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        $added = $this->request('POST', '/cart/items', ['product_id' => $lamp, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $trial = self::arrayOf($this->pages->try('checkout', null, '<!-- wp:orillacart/checkout-form /-->')['trial']);
        $draw = static function (int $page): string {
            global $wp_query;
            $kept = $wp_query;
            $wp_query = new \WP_Query(['page_id' => $page, 'post_status' => 'any']);
            try {
                return do_blocks('<!-- wp:orillacart/checkout /-->');
            } finally {
                $wp_query = $kept;
            }
        };
        try {
            self::assertStringContainsString('<button type="submit" class="wp-element-button orillacart-button orillacart-checkout__place">', $draw($this->before['checkout']->ID));
            $copy = $draw(self::numberAt($trial, 'page_id'));
            self::assertStringContainsString('no order can be placed here', $copy);
            self::assertStringContainsString('<button type="button" class="wp-element-button orillacart-button orillacart-checkout__place" disabled>', $copy);
        } finally {
            wp_delete_post($lamp, true);
            global $wpdb;
            \assert($wpdb instanceof \wpdb);
            foreach (['jobs', 'cart_lines', 'carts'] as $table) {
                $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
            }
        }
    }

    /** What the shop itself starts from is what the assistant may write: the rules refuse nothing the editor makes. */
    public function testTheShopsOwnLayoutsAndPatternsKeepTheRules(): void
    {
        $blocks = new WrittenBlocks(new WordPressOwnSites());
        $checked = 0;
        foreach (ArrangedPages::NAMES as $name) {
            self::assertNotSame('', $blocks->inside("orillacart/{$name}", $this->pages->allParts(), self::textAt($this->pages->show($name, null), 'content'), ''));
            ++$checked;
        }
        foreach (\WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern) {
            if (\is_array($pattern['categories'] ?? null) && \in_array(ShopPatterns::CATEGORY, $pattern['categories'], true) && \is_string($pattern['content'] ?? null)) {
                self::assertNotSame('', $blocks->page($pattern['content'], ''));
                ++$checked;
            }
        }
        self::assertGreaterThan(8, $checked);
    }

    public function testABlockIsToldWithItsSettingsItsPlaceAndItsParts(): void
    {
        $tools = $this->service(LayoutTools::class);
        $names = self::arrayOf($tools->answer('show_blocks', [])['names'] ?? null);
        self::assertContains('orillacart/products', $names);
        self::assertNotContains('orillacart/checkout', $names);

        $blocks = self::arrayOf($tools->answer('show_blocks', ['names' => ['orillacart/products', 'orillacart/checkout-note', 'core/heading', 'orillacart/checkout-form']])['blocks'] ?? null);
        self::assertSame('integer', self::at($blocks, 0, 'settings', 'perPage', 'type'));
        self::assertSame(['orillacart/checkout-form'], self::at($blocks, 1, 'stands_within'));
        self::assertStringContainsString('wp-block-heading', self::textAt($blocks, 2, 'html'));
        self::assertStringContainsString('orillacart/checkout-contact', self::textAt($blocks, 3, 'original_parts'));
        $this->refused('core/html', static fn(): mixed => $tools->answer('show_blocks', ['names' => ['core/html']]));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::kernel()->container()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private static function numberAt(mixed $data, string $key): int
    {
        $value = self::at($data, $key);
        self::assertIsInt($value);

        return $value;
    }

    /** @param \Closure(): mixed $ask */
    private function refused(string $why, \Closure $ask): void
    {
        try {
            $ask();
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($why, $e->getMessage());

            return;
        }
        self::fail('It was not refused.');
    }
}

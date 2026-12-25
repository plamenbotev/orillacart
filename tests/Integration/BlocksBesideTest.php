<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Extension\Storefront\SiteBlock;
use OrillaCart\Extension\Storefront\StandsBeside;
use OrillaCart\Platform\WordPress\Extensions\WordPressOwnSites;
use OrillaCart\Shared\WordPress\HookedLayout;
use OrillaCart\Storefront\Infrastructure\WordPress\BlocksBeside;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\AddOnSiteBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use Psr\Log\AbstractLogger;

/**
 * An add-on's block that takes its place by itself (PLAN 1347): in the layouts the shop starts from, on a page the
 * owner arranged, and gone for good once the owner took it out.
 */
final class BlocksBesideTest extends RestTestCase
{
    private const string GIFT = 'orillacart-addon/acme-gift';
    private const string SHOWN = '<p class="acme-gift">We wrap gifts.</p>';

    private int $lamp;
    /** @var list<int> */
    private array $pages = [];
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $passedOver;

    protected function setUp(): void
    {
        parent::setUp();
        unset($_COOKIE[CartCookie::NAME]);
        $this->actAs('administrator');
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Brass lamp', 'post_status' => 'publish']);
        self::assertIsInt($id);
        $this->lamp = $id;
        self::assertSame(200, $this->request('PUT', "/products/{$id}", ['price' => '30', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        $this->passedOver = new \ArrayObject();
        $logger = new class ($this->passedOver) extends AbstractLogger {
            /** @param \ArrayObject<int, string> $names */
            public function __construct(private readonly \ArrayObject $names) {}

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->names->append(\is_string($context['name'] ?? null) ? $context['name'] : (string) $message);
            }
        };
        $extensions = new FixedExtensions();
        $extensions->siteBlocks = [new class implements SiteBlock, StandsBeside {
            public function id(): string
            {
                return 'acme_gift';
            }

            public function title(): string
            {
                return 'Gift message';
            }

            public function description(): string
            {
                return '';
            }

            public function settings(): array
            {
                return [];
            }

            public function render(array $settings): string
            {
                return '<p class="acme-gift">We wrap gifts.</p>';
            }

            public function beside(): array
            {
                return ['cart-items' => self::AFTER, 'checkout-items' => self::BEFORE, 'cart-itemz' => self::AFTER];
            }
        }];
        new AddOnSiteBlocks($extensions, new BlocksBeside($logger), $logger)->register();
    }

    protected function tearDown(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        unregister_block_type(self::GIFT);
        unset($_COOKIE[CartCookie::NAME]);
        foreach ([$this->lamp, ...$this->pages] as $id) {
            wp_delete_post($id, true);
        }
        foreach (['jobs', 'cart_lines', 'carts'] as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
        }
        parent::tearDown();
    }

    /** The width and spacing its `supports` promise: WordPress gives blocks these settings at init, before add-ons' are registered (PLAN 1396). */
    public function testItsWidthAndSpacingAreSettingsItHas(): void
    {
        $wide = '<!-- wp:' . self::GIFT . ' {"align":"wide","style":{"spacing":{"padding":{"top":"10px"}}}} /-->';
        self::assertStringContainsString('"align":"wide"', new WrittenBlocks(new WordPressOwnSites())->page($wide, ''), 'the assistant may set them');

        $shown = do_blocks($wide);
        self::assertStringContainsString('alignwide', $shown);
        self::assertStringContainsString('padding-top:10px', $shown);
    }

    public function testItStandsInTheLayoutsTheShopStartsFrom(): void
    {
        $this->fill();

        $cart = do_blocks('<!-- wp:orillacart/cart /-->');
        self::assertSame(1, substr_count($cart, self::SHOWN));
        self::assertGreaterThan(strpos($cart, 'data-orillacart-part="cart-items"'), strpos($cart, self::SHOWN));

        $checkout = do_blocks('<!-- wp:orillacart/checkout /-->');
        self::assertSame(1, substr_count($checkout, self::SHOWN));
        self::assertLessThan(strpos($checkout, 'data-orillacart-part="checkout-items"'), strpos($checkout, self::SHOWN));
    }

    public function testABlockTheShopDoesNotHaveIsPassedOver(): void
    {
        self::assertSame(['orillacart/cart-items' => 'after', 'orillacart/checkout-items' => 'before'], \WP_Block_Type_Registry::get_instance()->get_registered(self::GIFT)?->block_hooks);
        self::assertSame(['cart-itemz'], $this->passedOver->getArrayCopy());
    }

    public function testItStandsOnAPageTheOwnerArrangedBeforeUntilTheOwnerTakesItOut(): void
    {
        if (!\function_exists('apply_block_hooks_to_content_from_post_object')) {
            self::markTestSkipped('This WordPress puts no blocks into a page by themselves.');
        }
        $this->fill();
        $arranged = '<!-- wp:orillacart/cart --><!-- wp:orillacart/filled-cart --><!-- wp:orillacart/cart-totals /--><!-- wp:orillacart/cart-items /--><!-- /wp:orillacart/filled-cart --><!-- wp:orillacart/empty-cart /--><!-- /wp:orillacart/cart -->';
        self::assertSame(1, substr_count($this->page($arranged), self::SHOWN));

        // What the editor starts a page from holds it, and each block it stands by remembers that it was offered.
        $edited = HookedLayout::edited($arranged);
        self::assertStringContainsString('<!-- wp:' . self::GIFT . ' /-->', $edited);
        self::assertSame(1, substr_count($this->page($edited), self::SHOWN), 'once, not beside itself again');
        $without = str_replace('<!-- wp:' . self::GIFT . ' /-->', '', $edited);
        self::assertStringNotContainsString(self::SHOWN, $this->page($without), 'the owner took it out');
    }

    /** The page's content as a visitor gets it. */
    private function page(string $content): string
    {
        $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Cart', 'post_content' => wp_slash($content)]);
        self::assertIsInt($id);
        $this->pages[] = $id;
        global $post;
        $before = $post;
        $post = get_post($id);
        try {
            $html = apply_filters('the_content', $post->post_content ?? '');
        } finally {
            $post = $before;
        }
        self::assertIsString($html);

        return $html;
    }

    private function fill(): void
    {
        $added = $this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $header = $added->get_headers()['Set-Cookie'] ?? '';
        self::assertIsString($header);
        $_COOKIE[CartCookie::NAME] = substr($header, \strlen(CartCookie::NAME) + 1, 64);
    }
}

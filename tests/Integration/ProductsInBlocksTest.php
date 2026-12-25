<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Jobs\Application\JobRunner;

/**
 * The product list made of blocks (design 86): the choices, the card and the row of a product, and what shows when
 * nothing is found, each as the owner arranged it.
 */
final class ProductsInBlocksTest extends RestTestCase
{
    private const array TABLES = ['jobs', 'failed_jobs', 'search_values', 'search_variants', 'search_documents', 'stock_levels', 'products'];
    private const string ARRANGED = '<!-- wp:orillacart/products --><!-- wp:orillacart/products-list -->'
        . '<!-- wp:orillacart/product-card --><!-- wp:orillacart/product-title {"level":3} /--><!-- wp:paragraph --><p>Ships today</p><!-- /wp:paragraph --><!-- /wp:orillacart/product-card -->'
        . '<!-- wp:orillacart/product-row --><!-- wp:orillacart/product-excerpt {"words":2} /--><!-- wp:orillacart/product-title {"level":4} /--><!-- /wp:orillacart/product-row -->'
        . '<!-- /wp:orillacart/products-list --><!-- wp:orillacart/products-none --><!-- wp:paragraph --><p>Ask us, we may have it.</p><!-- /wp:paragraph --><!-- /wp:orillacart/products-none --><!-- wp:orillacart/product-search /--><!-- /wp:orillacart/products -->';

    /** @var list<int> */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        $this->actAs('administrator');
        foreach (['Desk lamp', 'Floor lamp'] as $title) {
            $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => $title, 'post_excerpt' => 'Warm light for long evenings.', 'post_status' => 'publish']);
            self::assertIsInt($post);
            $this->posts[] = $post;
            self::assertSame(200, $this->request('PUT', "/products/{$post}", ['price' => '10', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        }
        wp_set_current_user(0);
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work(['search'], 100, 'test')->count() > 0);
    }

    protected function tearDown(): void
    {
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        $_GET = [];
        $this->clean();
        parent::tearDown();
    }

    public function testAnEmptyBlockShowsTheShopsLayout(): void
    {
        $html = do_blocks('<!-- wp:orillacart/products /-->');

        $regions = self::regions($html);
        self::assertSame(['products-search', 'products-sort', 'filters', 'products-count', 'products-layouts', 'products-list', 'products-none', 'products-pagination'], array_values(array_diff($regions, ['products-categories'])));
        self::assertSame(2, substr_count($html, '<li class="orillacart-product-card"'));
        self::assertStringNotContainsString('There are no products to show.', $html);

        $_GET = ['q' => 'no such thing'];
        $none = do_blocks('<!-- wp:orillacart/products /-->');
        self::assertStringContainsString('There are no products to show.', $none);
        self::assertStringNotContainsString('orillacart-product-card', $none);
        self::assertSame($regions, self::regions($none), 'the same places, for the script to fill again');
    }

    public function testTheCardTheRowAndWhatShowsWhenNothingIsFoundAreTheOwners(): void
    {
        $grid = do_blocks(self::ARRANGED);
        self::assertStringContainsString('<h3 class="orillacart-product-title">Desk lamp</h3>', $grid);
        self::assertSame(2, substr_count($grid, 'Ships today'));
        self::assertStringNotContainsString('Ask us', $grid);
        self::assertSame(['products-list', 'products-none', 'products-search'], self::regions($grid), 'no part the owner did not put there');

        $_GET = ['view' => 'list', 'in_stock' => '1'];
        $list = do_blocks(self::ARRANGED);
        self::assertStringContainsString('<h4 class="orillacart-product-title">Desk lamp</h4>', $list);
        self::assertStringContainsString('>Warm light…</p>', html_entity_decode($list));
        self::assertStringNotContainsString('Ships today', $list);
        self::assertStringContainsString('<input type="hidden" name="in_stock" value="1">', $list, 'searching keeps the other choices');
        self::assertStringContainsString('<input type="hidden" name="view" value="list">', $list);

        $_GET = ['q' => 'no such thing'];
        self::assertStringContainsString('Ask us, we may have it.', do_blocks(self::ARRANGED));
    }

    public function testWhatAVisitorPutsInTheAddressRunsNoShortcode(): void
    {
        $ran = 0;
        add_shortcode('oc_probe', static function () use (&$ran): string {
            ++$ran;

            return 'PROBE RAN';
        });
        try {
            $_GET = ['q' => 'lamp [oc_probe x=1]', 'category' => '[oc_probe]', 'tag' => '[oc_probe]', 'brand' => ['[oc_probe]'], 'min_price' => '1', 'view' => 'list'];
            $html = do_shortcode(do_blocks('<!-- wp:orillacart/products /-->'));
            self::assertStringContainsString('value="lamp [oc_probe x=1]"', html_entity_decode($html), 'the search shows what was typed');
            self::assertSame(0, $ran, 'in no field, link or list of what was chosen');
            self::assertStringNotContainsString('PROBE RAN', $html);
        } finally {
            remove_shortcode('oc_probe');
        }
    }

    public function testTheBlocksInsideFollowTheirOwnProductsBlock(): void
    {
        $html = do_blocks('<!-- wp:orillacart/products {"perPage":1} --><!-- wp:orillacart/products-count /--><!-- /wp:orillacart/products --><!-- wp:orillacart/products {"featured":true} --><!-- wp:orillacart/products-count /--><!-- wp:orillacart/products-none /--><!-- /wp:orillacart/products -->');

        self::assertStringContainsString('Showing 1–1 of 2', $html);
        self::assertSame(1, substr_count($html, 'Showing'), 'nothing is featured');
        self::assertStringContainsString('There are no products to show.', $html);
    }

    public function testTheEditorDrawsTheChoicesFromAnExample(): void
    {
        $this->actAs('administrator');
        foreach (['products-sort' => 'Recommended', 'products-count' => '2 products', 'products-pagination' => 'rel="next"', 'active-filters' => 'In stock only', 'product-filters' => 'Availability', 'products-layouts' => 'Grid'] as $part => $shown) {
            self::assertStringContainsString($shown, do_blocks("<!-- wp:orillacart/{$part} {\"preview\":true} /-->"), $part);
        }
    }

    /**
     * @return list<string>
     */
    private static function regions(string $html): array
    {
        preg_match_all('/data-orillacart-region="([a-z-]+)"/', $html, $found);

        return $found[1];
    }

    private function clean(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        foreach (self::TABLES as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
        }
    }
}

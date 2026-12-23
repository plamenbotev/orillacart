<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Search\Infrastructure\WordPress\IndexChanges;

/**
 * PLAN 1029: on a site without a persistent object cache the total and the filters' counts of a listing as every
 * visitor meets it are kept from one request to the next, for a minute or until the index changes; a listing of
 * the shopper's own choices is counted each time.
 */
final class ListingCountsKeptTest extends RestTestCase
{
    private const array TABLES = ['jobs', 'failed_jobs', 'search_values', 'search_variants', 'search_documents', 'stock_levels', 'products'];

    /** @var list<int> */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (wp_using_ext_object_cache()) {
            self::markTestSkipped('The site has a persistent object cache, which keeps the listings itself.');
        }
        $this->clean();
        $this->actAs('administrator');
        foreach (['Desk lamp', 'Floor lamp'] as $title) {
            $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => $title, 'post_status' => 'publish']);
            self::assertIsInt($post);
            $this->posts[] = $post;
            self::assertSame(200, $this->request('PUT', "/products/{$post}", ['price' => '10', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        }
        wp_set_current_user(0);
        $this->index();
    }

    protected function tearDown(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        $_GET = [];
        $this->clean();
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_orillacart\\_listing\\_%' OR option_name LIKE '\\_transient\\_timeout\\_orillacart\\_listing\\_%'");
        wp_cache_flush();
        parent::tearDown();
    }

    public function testTheNextRequestReusesTheCountsUntilTheIndexChanges(): void
    {
        self::assertSame(2, $this->total(), 'counted, and kept');

        $this->loseOneBehindTheShopsBack();
        self::assertSame(2, $this->total(), 'the next request counts nothing');

        IndexChanges::record();
        self::assertSame(1, $this->total(), 'the index changed: counted anew');
    }

    public function testAChangeToAProductIsSeenAtOnce(): void
    {
        self::assertSame(2, $this->total());

        wp_delete_post($this->posts[1], true);
        $this->index();

        self::assertSame(1, $this->total());
    }

    public function testOnlyWhatIsInStockIsAListingEveryVisitorMeetsToo(): void
    {
        $_GET = ['in_stock' => '1'];
        self::assertSame(2, $this->total());

        $this->loseOneBehindTheShopsBack();

        self::assertSame(2, $this->total(), 'kept');
    }

    public function testAListingOfTheShoppersOwnChoicesIsCountedEachTime(): void
    {
        $_GET = ['price_min' => '5'];
        self::assertSame(2, $this->total());

        $this->loseOneBehindTheShopsBack();

        self::assertSame(1, $this->total());
    }

    /** How many products the Products block says match, as a request of its own: with nothing of the one before in memory. */
    private function total(): int
    {
        wp_cache_flush();
        $html = do_blocks('<!-- wp:orillacart/products {"perPage":12} /-->');
        self::assertSame(1, preg_match('~orillacart-products-count" role="status"[^>]*>(?:Showing \d+–\d+ of )?(\d+)~u', $html, $found), $html);

        return (int) $found[1];
    }

    /** The index catches up with the products, as the shop's worker has it do. */
    private function index(): void
    {
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work(['search'], 100, 'test')->count() > 0);
    }

    /** A product leaves the index with no word of it to the shop, as nothing in the shop does. */
    private function loseOneBehindTheShopsBack(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        foreach (['search_values', 'search_variants', 'search_documents'] as $table) {
            $wpdb->delete("{$wpdb->prefix}orillacart_{$table}", ['product_id' => $this->posts[0]], ['%d']);
        }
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

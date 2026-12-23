<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Platform\Doctrine\DatabaseMigrator;
use OrillaCart\Platform\Kernel;
use OrillaCart\Search\Application\Dto\FacetCount;
use OrillaCart\Search\Application\Dto\OptionFilter;
use OrillaCart\Search\Application\Dto\SearchQuery;
use OrillaCart\Search\Application\Dto\SearchResult;
use OrillaCart\Search\Application\Dto\SearchSort;
use OrillaCart\Search\Application\ShopSearch;

/**
 * PLAN 1031: the database's search index keeps every option value with a variant, one of the whole product with
 * each of its variants, so a search asks one variant for all the options chosen and what it reads follows the
 * products that match, not the size of the catalogue.
 */
final class SearchValuesOfVariantsTest extends RestTestCase
{
    private const array TABLES = ['jobs', 'failed_jobs', 'search_values', 'search_variants', 'search_documents', 'stock_levels', 'stockrooms', 'variations', 'products'];
    /** Products the index holds besides the test's own, written straight into it. */
    private const int OTHERS = 3000;
    private const int FIRST_OTHER = 5000000;

    /** @var list<int> */
    private array $posts = [];
    private int $coat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        $this->actAs('administrator');
        $this->coat = $this->product('Coat', ['price' => '30', 'stock_mode' => 'always_available', 'attributes' => [
            ['name' => 'Material', 'options' => [['name' => 'Wool']]],
            ['name' => 'Size', 'options' => [['name' => 'S'], ['name' => 'M']]],
        ]]);
        $this->product('Scarf', ['price' => '15', 'stock_mode' => 'always_available', 'attributes' => [['name' => 'Material', 'options' => [['name' => 'Silk']]]]]);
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
        $this->clean();
        parent::tearDown();
    }

    public function testAnOptionOfTheWholeProductIsFoundTogetherWithAVariantsOwn(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $kept = $wpdb->get_results("SELECT facet, value, variant_id IS NULL AS whole FROM {$wpdb->prefix}orillacart_search_values WHERE product_id = {$this->coat} AND facet IN ('attr:material', 'attr:size') ORDER BY facet, value", ARRAY_N);
        self::assertSame([['attr:material', 'wool', '0'], ['attr:size', 'm', '0'], ['attr:size', 's', '0']], $kept, 'each with the variant the product is sold as');

        self::assertSame([$this->coat], $this->search(['Material' => ['Wool'], 'Size' => ['M']])->ids);
        self::assertSame([], $this->search(['Material' => ['Silk'], 'Size' => ['M']])->ids, 'no one product is both');
        self::assertSame([$this->coat], $this->search(['Material' => ['Wool'], 'Size' => ['S', 'M']], inStockOnly: true)->ids);
        self::assertSame([$this->coat], $this->search(['Material' => ['Wool'], 'Size' => ['M']], priceMin: '25')->ids);
        self::assertSame([], $this->search(['Material' => ['Wool'], 'Size' => ['M']], priceMin: '40')->ids, 'the coat costs 30');

        $wool = $this->search(['Material' => ['Wool'], 'Size' => []], inStockOnly: true, facets: true);
        self::assertSame(['m' => 1, 's' => 1], $this->counts($wool, 'size'), 'the sizes in wool');
        self::assertSame(['silk' => 1, 'wool' => 1], $this->counts($wool, 'material'), 'the materials, whatever is chosen of them');
        self::assertSame(['30', '30'], $wool->priceRange);
        self::assertSame([], $this->counts($this->search(['Material' => ['Silk'], 'Size' => []], facets: true), 'size'), 'the scarf has no size');
    }

    public function testAFilteredSearchReadsTheProductsThatMatchNotTheCatalogue(): void
    {
        $this->shirts();
        self::assertSame(self::OTHERS + 1, $this->search(['Material' => [], 'Size' => ['M']])->total);

        // The start of a SKU finds its products: a few named by their ids, many asked of each document.
        self::assertSame([111, self::OTHERS, 0], array_map(fn(string $words): int => $this->words($words)->total, ['BULK-12', 'bulk', 'bulk-x']));
        self::assertSame([self::FIRST_OTHER + 2999], $this->words('bulk-2999')->ids);

        $before = $this->rowsRead();
        $found = $this->search(['Material' => ['Wool'], 'Size' => ['M']], facets: true);
        $read = $this->rowsRead() - $before;

        self::assertSame([[$this->coat], 1], [$found->ids, $found->total]);
        self::assertSame(['cotton' => self::OTHERS, 'wool' => 1], $this->counts($found, 'material'), 'the materials in M are still counted: every one of them');
        // The count of a filter reads the values of that filter, each asked for the rest (here two filters of 3000
        // values); the search, the total, the price range and the other counts read the one product. Before, each
        // of them walked every product and its variants: 54 000 rows here.
        self::assertLessThan(5 * self::OTHERS, $read);
    }

    public function testTheUpgradeMovesAProductsOptionsToItsVariants(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $values = "{$wpdb->prefix}orillacart_search_values";
        // As the index before kept the coat: wool once, for the whole product.
        $wpdb->delete($values, ['product_id' => $this->coat, 'facet' => 'attr:material']);
        $wpdb->insert($values, ['product_id' => $this->coat, 'variant_id' => null, 'facet' => 'attr:material', 'value' => 'wool', 'label' => 'Wool']);
        $wpdb->insert($values, ['product_id' => $this->coat, 'variant_id' => null, 'facet' => 'sku', 'value' => 'coat-1', 'label' => 'COAT-1']);
        self::assertSame([], $this->search(['Material' => ['Wool'], 'Size' => ['M']])->ids, 'not found as it was kept');

        // Twice: an upgrade cut off halfway runs again.
        foreach ([1, 2] as $run) {
            self::assertSame(1, $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_migrations WHERE version LIKE '%Version20261216100000'"), "run {$run}");
            $migrator = new Kernel(SiteContext::now())->container()->get(DatabaseMigrator::class);
            self::assertInstanceOf(DatabaseMigrator::class, $migrator);
            $migrator->migrate();
        }

        $kept = $wpdb->get_results("SELECT facet, value, variant_id IS NULL AS whole FROM {$values} WHERE product_id = {$this->coat} AND facet IN ('attr:material', 'sku') ORDER BY facet, value", ARRAY_N);
        self::assertSame([['attr:material', 'wool', '0'], ['sku', 'coat-1', '1']], $kept, 'wool with the variant, once; the SKU still the product\'s');
        self::assertSame([$this->coat], $this->search(['Material' => ['Wool'], 'Size' => ['M']])->ids);
    }

    public function testAFiltersCountReadsPriceAndStockWithItsValues(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $kept = $wpdb->get_results("SELECT value, CAST(price AS SIGNED), in_stock FROM {$wpdb->prefix}orillacart_search_values WHERE product_id = {$this->coat} ORDER BY facet, value", ARRAY_N);
        self::assertSame([['wool', '30', '1'], ['m', '30', '1'], ['s', '30', '1']], $kept, 'each value with its variant\'s price and stock');

        $this->shirts();
        $before = $this->rowsRead();
        $found = $this->search(['Material' => [], 'Size' => []], inStockOnly: true, priceMin: '5', priceMax: '20', facets: true);
        $read = $this->rowsRead() - $before;

        self::assertSame(self::OTHERS + 1, $found->total, 'the shirts at 10 and the scarf at 15');
        self::assertSame([['cotton' => self::OTHERS, 'silk' => 1], ['m' => self::OTHERS]], [$this->counts($found, 'material'), $this->counts($found, 'size')]);
        // Each count reads its filter's values, with the price and stock beside them. Before, each value was asked
        // for its variant as well: 12 000 rows more here.
        self::assertLessThan(8 * self::OTHERS, $read);
    }

    public function testAFiltersValueIsCalledByItsWholeLabelAndTheSameWhicheverRowComesFirst(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $values = "{$wpdb->prefix}orillacart_search_values";
        $long = 'Merino wool from the high pastures, spun and woven by hand';
        // Longer than what the index of the counts holds of it (PLAN 1340), and spelled by another product otherwise.
        $wpdb->update($values, ['label' => $long, 'spelling' => mb_substr($long, 0, 40)], ['product_id' => $this->coat, 'value' => 'wool']);
        $wpdb->query("INSERT INTO {$values} (product_id, variant_id, facet, value, label, spelling, price, in_stock) VALUES (" . self::FIRST_OTHER . ', ' . self::FIRST_OTHER . ", 'attr:size', 'm', 'm', 'm', 10, 1)");

        $result = $this->search(['Material' => [], 'Size' => []], facets: true);
        self::assertContains($long, array_map(static fn(FacetCount $count): string => $count->label, $result->facet('material')->values ?? []));
        self::assertContains('M', array_map(static fn(FacetCount $count): string => $count->label, $result->facet('size')->values ?? []), 'the least by bytes of "M" and "m"');
        self::assertNotContains('m', array_map(static fn(FacetCount $count): string => $count->label, $result->facet('size')->values ?? []));
    }

    public function testTheVariantsOfTwoOptionsAreLookedUpOnceARequest(): void
    {
        $this->shirts();
        $before = $this->rowsRead();
        // M is the 3000 shirts' and the coat's, wool the coat's alone.
        $found = $this->search(['Size' => ['M'], 'Material' => ['Wool']], facets: true);
        $read = $this->rowsRead() - $before;

        self::assertSame([[$this->coat], 1], [$found->ids, $found->total]);
        self::assertSame([['cotton' => self::OTHERS, 'wool' => 1], ['m' => 1, 's' => 1]], [$this->counts($found, 'material'), $this->counts($found, 'size')]);
        // The wool variants in M are found once, from the wool, and the coat named to the total, the page and the
        // counts of categories and brands; only the two filters' own counts read their 3000 values, each asked
        // for the other option. Before, each of those four walked the variants in M: 24 000 rows more.
        self::assertLessThan(4 * self::OTHERS, $read);
    }

    public function testASortByPriceReadsItsPageFromAnIndexAndWhatHasNoPriceComesLast(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $documents = "{$wpdb->prefix}orillacart_search_documents";
        self::assertSame([['0', '-30.0000']], $wpdb->get_results("SELECT unpriced, price_down FROM {$documents} WHERE product_id = {$this->coat}", ARRAY_N), 'the index keeps what the sorts read');
        $this->shirts();
        // A product whose price shoppers ask for.
        $ask = self::FIRST_OTHER - 1;
        $wpdb->query("INSERT INTO {$documents} (product_id, title, text, price_min, price_max, unpriced, price_down, in_stock, featured, on_sale, menu_order, published_at, locale, original) VALUES ({$ask}, 'Ask', '', NULL, NULL, 1, NULL, 1, 0, 0, 0, '2026-01-01 00:00:00', '', 1)");
        $wpdb->get_results("ANALYZE TABLE {$documents}");
        $shirt = static fn(int $n): int => self::FIRST_OTHER + $n;

        $before = $this->rowsRead();
        $cheapest = $this->search([], sort: SearchSort::PriceAscending, count: false)->ids;
        $dearest = $this->search([], sort: SearchSort::PriceDescending, count: false)->ids;
        $read = $this->rowsRead() - $before;

        self::assertSame([$shirt(0), $shirt(1), $shirt(2)], \array_slice($cheapest, 0, 3), 'at one price, by name');
        self::assertSame([$this->coat, $this->posts[1], $shirt(0)], \array_slice($dearest, 0, 3));
        // Two pages of twelve, each read from its index in the order asked for. Before, every product was read and
        // sorted for each: 6 000 rows here.
        self::assertLessThan(200, $read);

        $all = self::OTHERS + 3;
        self::assertSame([$shirt(self::OTHERS - 1), $this->posts[1], $this->coat, $ask], $this->search([], sort: SearchSort::PriceAscending, count: false, offset: $all - 4)->ids);
        self::assertSame($ask, $this->search([], sort: SearchSort::PriceDescending, count: false, offset: $all - 1)->ids[0] ?? null, 'last the other way too');
    }

    public function testThePriceRangeOfAChosenOptionReadsThatOptionsVariants(): void
    {
        $this->shirts();
        $before = $this->rowsRead();
        // Wool is the coat's alone. The counts come with the range: the materials' own reads its 3 000 values.
        $found = $this->search(['Material' => ['Wool']], rangeOnly: true);
        $read = $this->rowsRead() - $before;

        self::assertSame(['30', '30'], $found->priceRange);
        // The wool variants' prices are read with their values. Before, each of the 3 000 variants was read and
        // asked for its wool: 6 000 rows more.
        self::assertLessThan(self::OTHERS + self::OTHERS / 2, $read);
    }

    public function testAPageAfterTheCountsIsToldTheProductsTheyFound(): void
    {
        $this->shirts();
        // M and cotton are the 3 000 shirts': found by matching the two options' values, variant by variant.
        $counted = $this->search(['Size' => ['M'], 'Material' => ['Cotton']], facets: true);
        self::assertSame(self::OTHERS, $counted->total);
        self::assertNotNull($counted->found);
        self::assertCount(self::OTHERS, $counted->found);

        $before = $this->rowsRead();
        $page = $this->search(['Size' => ['M'], 'Material' => ['Cotton']], count: false, found: $counted->found);
        $read = $this->rowsRead() - $before;

        self::assertSame($counted->ids, $page->ids);
        // The page of a listing whose counts are known (the Products block beside the filters, a listing kept for a
        // minute) is named the products instead of finding them again: 6 000 rows here.
        self::assertLessThan(self::OTHERS, $read);
        // One option, or none, finds its products in an index as before: nothing to hand on.
        self::assertNull($this->search(['Size' => ['M'], 'Material' => []])->found);
    }

    public function testTheUpgradeKeepsWhatTheSortsByPriceRead(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $documents = "{$wpdb->prefix}orillacart_search_documents";
        // As the index before kept them.
        $wpdb->query("UPDATE {$documents} SET unpriced = 0, price_down = NULL");

        foreach ([1, 2] as $run) {
            self::assertSame(1, $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_migrations WHERE version LIKE '%Version20261217110000'"), "run {$run}");
            $migrator = new Kernel(SiteContext::now())->container()->get(DatabaseMigrator::class);
            self::assertInstanceOf(DatabaseMigrator::class, $migrator);
            $migrator->migrate();
        }

        self::assertSame([['0', '-30.0000'], ['0', '-15.0000']], $wpdb->get_results("SELECT unpriced, price_down FROM {$documents} ORDER BY price_down", ARRAY_N));
        self::assertSame([$this->coat, $this->posts[1]], $this->search([], sort: SearchSort::PriceDescending)->ids);
    }

    public function testTheUpgradeGivesTheValuesTheirVariantsPriceAndStock(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $values = "{$wpdb->prefix}orillacart_search_values";
        // As the index before kept them.
        $wpdb->query("UPDATE {$values} SET price = NULL, in_stock = 0");

        foreach ([1, 2] as $run) {
            self::assertSame(1, $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_migrations WHERE version LIKE '%Version20261216180000'"), "run {$run}");
            $migrator = new Kernel(SiteContext::now())->container()->get(DatabaseMigrator::class);
            self::assertInstanceOf(DatabaseMigrator::class, $migrator);
            $migrator->migrate();
        }

        self::assertSame('0', $wpdb->get_var("SELECT COUNT(*) FROM {$values} WHERE variant_id IS NOT NULL AND (price IS NULL OR in_stock = 0)"));
        self::assertSame(['m' => 1, 's' => 1], $this->counts($this->search(['Size' => []], inStockOnly: true, priceMin: '25', facets: true), 'size'));
    }

    /** Cotton shirts in M at 10, in stock, written straight into the index: removed with the test's tables. */
    private function shirts(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $digits = '(SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
        $numbers = "(SELECT a.n + b.n * 10 + c.n * 100 + d.n * 1000 AS n FROM {$digits} a, {$digits} b, {$digits} c, {$digits} d) numbers WHERE numbers.n < " . self::OTHERS;
        $id = self::FIRST_OTHER . ' + numbers.n';
        $wpdb->query("INSERT INTO {$wpdb->prefix}orillacart_search_documents (product_id, title, text, price_min, price_max, unpriced, price_down, in_stock, featured, on_sale, menu_order, published_at, locale, original) SELECT {$id}, CONCAT('Shirt ', LPAD(numbers.n, 4, '0')), '', 10, 10, 0, -10, 1, 0, 0, 0, '2026-01-01 00:00:00', '', 1 FROM {$numbers}");
        $wpdb->query("INSERT INTO {$wpdb->prefix}orillacart_search_variants (variant_id, product_id, price, in_stock) SELECT {$id}, {$id}, 10, 1 FROM {$numbers}");
        foreach (['attr:material' => 'cotton', 'attr:size' => 'm'] as $facet => $value) {
            $wpdb->query("INSERT INTO {$wpdb->prefix}orillacart_search_values (product_id, variant_id, facet, value, label, price, in_stock) SELECT {$id}, {$id}, '{$facet}', '{$value}', '{$value}', 10, 1 FROM {$numbers}");
        }
        $wpdb->query("INSERT INTO {$wpdb->prefix}orillacart_search_values (product_id, variant_id, facet, value, label) SELECT {$id}, NULL, 'sku', CONCAT('bulk-', numbers.n), CONCAT('BULK-', numbers.n) FROM {$numbers}");
        foreach (['search_documents', 'search_variants', 'search_values'] as $table) {
            $wpdb->get_results("ANALYZE TABLE {$wpdb->prefix}orillacart_{$table}");
        }
    }

    /**
     * @param array<string, list<string>> $options the values chosen of each attribute, none to count it only
     * @param list<int>|null              $found   the products an earlier search of the same choices found
     */
    private function search(array $options, bool $inStockOnly = false, ?string $priceMin = null, ?string $priceMax = null, bool $facets = false, SearchSort $sort = SearchSort::Order, bool $count = true, int $offset = 0, ?array $found = null, bool $rangeOnly = false): SearchResult
    {
        $search = self::kernel()->container()->get(ShopSearch::class);
        self::assertInstanceOf(ShopSearch::class, $search);

        return $search->search(new SearchQuery(
            options: array_map(static fn(string $name, array $values): OptionFilter => new OptionFilter(strtolower($name), [$name], $values), array_keys($options), array_values($options)),
            priceMin: $priceMin,
            priceMax: $priceMax,
            inStockOnly: $inStockOnly,
            sort: $sort,
            offset: $offset,
            limit: $rangeOnly ? 0 : 12,
            facets: $facets || $rangeOnly,
            count: $count && !$rangeOnly,
            found: $found,
        ));
    }

    private function words(string $words): SearchResult
    {
        $search = self::kernel()->container()->get(ShopSearch::class);
        self::assertInstanceOf(ShopSearch::class, $search);

        return $search->search(new SearchQuery(text: $words));
    }

    /**
     * @return array<string, int> the products of each value
     */
    private function counts(SearchResult $result, string $key): array
    {
        $counts = [];
        foreach ($result->facet($key)->values ?? [] as $value) {
            $counts[$value->value] = $value->count;
        }

        return $counts;
    }

    /** The rows this connection has read by walking an index or a table, as the database counts them. */
    private function rowsRead(): int
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $read = 0;
        foreach ((array) $wpdb->get_col("SHOW SESSION STATUS WHERE Variable_name IN ('Handler_read_next', 'Handler_read_rnd_next', 'Handler_read_key')", 1) as $count) {
            $read += is_numeric($count) ? (int) $count : 0;
        }

        return $read;
    }

    /**
     * @param array<string, mixed> $details
     */
    private function product(string $title, array $details): int
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => $title, 'post_status' => 'publish']);
        self::assertIsInt($id);
        $this->posts[] = $id;
        $saved = $this->request('PUT', "/products/{$id}", $details, nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));

        return $id;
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

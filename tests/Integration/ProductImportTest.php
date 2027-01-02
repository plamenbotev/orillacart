<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductTagTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Exchange\Application\ProductImports;
use OrillaCart\Jobs\Application\JobRunner;

/**
 * A products file imported by its job on MySQL: a refused row rolls its transaction back without a second import
 * record or a batch run again, rows are written as the user who uploaded the file with their backslashes and cleaned
 * of what only the upload's own request could allow, SKUs
 * match as the database's unique index has them, and a file Excel saved in Windows-1252 reads right.
 */
final class ProductImportTest extends RestTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    public function testARefusedRowNeitherRepeatsTheBatchNorMakesASecondRecord(): void
    {
        $user = $this->actAs('administrator');
        $imports = self::kernel()->container()->get(ProductImports::class);
        self::assertInstanceOf(ProductImports::class, $imports);
        $file = tempnam(sys_get_temp_dir(), 'import');
        self::assertIsString($file);
        $description = '"C:\\lamps\\brass <iframe src=""https://example.com""></iframe>"';
        file_put_contents($file, mb_convert_encoding(implode("\n", [
            'sku,name,price,description',
            'IMP-LAMP,Café lamp,30,' . $description,
            'IMP-BAD,Broken,lots,',
            '',
            'imp-lamp,,32,' . $description,
            'IMP-BULB,Bulb,3,',
        ]) . "\n", 'Windows-1252', 'UTF-8'));
        $view = $imports->upload($file, 'products.csv', $user);
        $imports->start($view->id);
        wp_set_current_user(0);
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        for ($runs = 0; $runs < 5 && $runner->work(['imports'], 10, 'test')->count() > 0; ++$runs);

        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        self::assertSame('1', (string) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}orillacart_product_imports"), 'one record, however the rows went');
        // Read from the table: this test's entity manager still holds the import as the start left it.
        $table = $wpdb->prefix . 'orillacart_product_imports';
        $done = $wpdb->get_row("SELECT status, done, created, updated, failed, errors FROM {$table} WHERE id = {$view->id}", ARRAY_A);
        self::assertIsArray($done);
        $cell = static fn(string $name): string => \is_scalar($done[$name] ?? null) ? (string) $done[$name] : '';
        self::assertSame(['done', '4', '2', '1', '1'], [$cell('status'), $cell('done'), $cell('created'), $cell('updated'), $cell('failed')], (string) wp_json_encode($done));
        self::assertSame(['Row 3: price: "lots" is not an amount such as 19.90.'], json_decode($cell('errors'), true));

        $lamps = get_posts(['post_type' => ProductPostType::NAME, 'title' => 'Café lamp', 'post_status' => 'any', 'numberposts' => -1]);
        self::assertCount(1, $lamps, 'the case of the SKU aside, the second row found the lamp');
        $lamp = $lamps[0];
        self::assertInstanceOf(\WP_Post::class, $lamp);
        self::assertSame(['publish', $user], [$lamp->post_status, (int) $lamp->post_author]);
        self::assertStringStartsWith('C:\\lamps\\brass', $lamp->post_content, 'the backslashes stay');
        self::assertStringNotContainsString('<iframe', $lamp->post_content, 'cleaned, an administrator\'s file too: the job knows the user, not what they came with (a key held to a role)');
        $products = self::kernel()->container()->get(ProductService::class);
        self::assertInstanceOf(ProductService::class, $products);
        self::assertSame(['32', 'imp-lamp'], [$products->product($lamp->ID)->price, $products->product($lamp->ID)->sku]);
        self::assertSame([], get_posts(['post_type' => ProductPostType::NAME, 'title' => 'Broken', 'post_status' => 'any', 'fields' => 'ids']), 'the refused row made nothing');
    }

    public function testHtmlStaysAsItIsOnlyWhereTheUploadSaidSoAndItsUserStillMay(): void
    {
        $imports = self::kernel()->container()->get(ProductImports::class);
        self::assertInstanceOf(ProductImports::class, $imports);
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        $content = [];
        foreach (['administrator' => 'IMP-ADMIN', 'author' => 'IMP-AUTHOR'] as $role => $sku) {
            $user = $this->actAs($role);
            $file = tempnam(sys_get_temp_dir(), 'import');
            self::assertIsString($file);
            file_put_contents($file, "sku,name,price,description\n{$sku},{$sku},3,\"Seen <iframe src=\"\"https://example.com\"\"></iframe>\"\n");
            // The request said its user may: for the author that was never so, and WordPress still decides by the user.
            $view = $imports->upload($file, 'products.csv', $user, html: true);
            $imports->start($view->id);
            wp_set_current_user(0);
            for ($runs = 0; $runs < 5 && $runner->work(['imports'], 10, 'test')->count() > 0; ++$runs);
            $posts = get_posts(['post_type' => ProductPostType::NAME, 'title' => $sku, 'post_status' => 'any', 'numberposts' => 1]);
            self::assertInstanceOf(\WP_Post::class, $posts[0] ?? null);
            $content[$role] = [$posts[0]->post_content, user_can($user, 'unfiltered_html')];
        }
        self::assertSame($content['administrator'][1], str_contains($content['administrator'][0], '<iframe'), 'as it is for a user who may write it so (on a network, only a super admin)');
        self::assertFalse($content['author'][1]);
        self::assertStringNotContainsString('<iframe', $content['author'][0], 'said at the upload, but its user may not: cleaned');
        self::assertFalse(has_filter('content_save_pre', 'wp_filter_post_kses') === false && !current_user_can('unfiltered_html'), 'the cleaning is as it was for whoever asks next');
    }

    public function testTermNamesComeBackFromWordPressAsTheyWereGiven(): void
    {
        $posts = new WordPressProductPosts();
        $id = $posts->create('Bulb', 'draft');
        $category = TermNames::path(['Imp Tables & Chairs', 'Big > small "one"']);
        $posts->change($id, new ProductPostChange(categories: [$category], brands: ['Imp Brand & Co'], tags: ['Imp A | B', "Imp Rock 'n' roll", 'Imp C:\\Desk']));

        $post = $posts->of([$id])[$id];
        self::assertSame([[$category], ['Imp Brand & Co'], ['Imp A | B', 'Imp C:\\Desk', "Imp Rock 'n' roll"]], [$post->categories, $post->brands, $this->sorted($post->tags)], 'no &amp;: WordPress keeps the names encoded (PLAN 1102)');

        // Given again, the names find the terms they made: none is made twice.
        $count = static function (string $taxonomy): int {
            $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'ids', 'lang' => '']);

            return \is_array($terms) ? \count($terms) : 0;
        };
        $before = [$count(ProductCategoryTaxonomy::NAME), $count(ProductTagTaxonomy::NAME), $count(ProductBrandTaxonomy::NAME)];
        $posts->change($id, new ProductPostChange(categories: $post->categories, brands: $post->brands, tags: $post->tags));
        self::assertSame($before, [$count(ProductCategoryTaxonomy::NAME), $count(ProductTagTaxonomy::NAME), $count(ProductBrandTaxonomy::NAME)]);
        self::assertEquals($post, $posts->of([$id])[$id]);
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }

    private function clean(): void
    {
        foreach ([ProductCategoryTaxonomy::NAME, ProductTagTaxonomy::NAME, ProductBrandTaxonomy::NAME] as $taxonomy) {
            $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'search' => 'Imp ', 'lang' => '']);
            foreach (\is_array($terms) ? $terms : [] as $term) {
                if ($term instanceof \WP_Term) {
                    $children = get_term_children($term->term_id, $taxonomy);
                    foreach (\is_array($children) ? $children : [] as $child) {
                        wp_delete_term(is_numeric($child) ? (int) $child : 0, $taxonomy);
                    }
                    wp_delete_term($term->term_id, $taxonomy);
                }
            }
        }
        foreach (get_posts(['post_type' => ProductPostType::NAME, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 's' => '']) as $left) {
            if (\in_array(get_the_title((int) $left), ['Café lamp', 'Broken', 'Bulb'], true)) {
                wp_delete_post((int) $left, true);
            }
        }
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_product_imports");
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_products WHERE sku IN ('IMP-LAMP', 'IMP-BULB')");
    }
}

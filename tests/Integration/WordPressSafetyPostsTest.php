<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Application\SafetyPosts;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\SafetyMeta;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductContent;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressSafetyPosts;
use OrillaCart\Tests\Fixtures\Catalog\SafetyPostsContract;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;

/** The products' safety words in WordPress's posts, to the same contract as the tests' (InMemorySafetyPostsTest). */
final class WordPressSafetyPostsTest extends SafetyPostsContract
{
    /** @var list<int> */
    private array $made = [];
    private TestShop $shop;
    private FakeContentLanguages $languages;
    private WordPressSafetyPosts $posts;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->languages = new FakeContentLanguages();
        $this->posts = new WordPressSafetyPosts(new ProductTranslations($this->languages, $this->shop->productRecords, new WordPressProductContent($this->languages)));
    }

    protected function tearDown(): void
    {
        foreach ($this->made as $id) {
            get_post_type($id) === 'attachment' ? wp_delete_attachment($id, true) : wp_delete_post($id, true);
        }
    }

    public function testOnlyPdfsOfTheMediaLibraryAreInstructionFiles(): void
    {
        $product = $this->product();
        $manual = $this->file('manual.pdf', 'application/pdf');
        $script = $this->file('page.html', 'text/html');
        update_post_meta($product, SafetyMeta::FILES, [$manual, $script, 2_000_000_000, $manual]);

        $words = $this->posts->words($product);
        self::assertSame([['name' => 'manual.pdf', 'url' => (string) wp_get_attachment_url($manual)]], $words->files);

        $writer = new WordPressProductPosts();
        $writer->change($product, new ProductPostChange(warnings: 'Hot. C:\\lamps', safetyFiles: []));
        self::assertSame(['Hot. C:\\lamps', []], [$writer->of([$product])[$product]->warnings, $writer->of([$product])[$product]->safetyFiles]);
        $writer->change($product, new ProductPostChange(safetyFiles: [(string) wp_get_attachment_url($manual)]));
        self::assertSame([(string) wp_get_attachment_url($manual)], $writer->of([$product])[$product]->safetyFiles);
        $this->expectException(\InvalidArgumentException::class);
        $writer->change($product, new ProductPostChange(safetyFiles: [(string) wp_get_attachment_url($script)]));
    }

    public function testMarkupInWarningsIsTakenOut(): void
    {
        $product = $this->product();
        update_post_meta($product, SafetyMeta::WARNINGS, "Hot <script>alert(1)</script>\nMind it");

        self::assertSame("Hot \nMind it", $this->posts->words($product)->warnings);
    }

    protected function posts(): SafetyPosts
    {
        return $this->posts;
    }

    protected function product(bool $published = true, bool $picture = false): int
    {
        $id = $this->post($published ? 'publish' : 'draft');
        $this->shop->content->add($id, 'Lamp', $published);
        $this->shop->products->save($id, new SaveProduct('10'));
        $this->languages->translate(['en' => $id]);
        if ($picture) {
            update_post_meta($id, '_thumbnail_id', $this->file('lamp.jpg', 'image/jpeg'));
        }

        return $id;
    }

    protected function say(int $product, string $locale, string $warnings): void
    {
        $post = $product;
        if ($locale !== '') {
            $language = $this->languages->forLocale($locale);
            self::assertNotNull($language);
            $post = $this->post('publish');
            $this->languages->addPostTranslation($product, $post, $language);
        }
        update_post_meta($post, SafetyMeta::WARNINGS, $warnings);
    }

    private function post(string $status): int
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_status' => $status, 'post_title' => 'Zz safe lamp'], true);
        self::assertIsInt($id);

        return $this->made[] = $id;
    }

    private function file(string $name, string $type): int
    {
        $id = wp_insert_attachment(['post_mime_type' => $type, 'post_title' => $name, 'post_status' => 'inherit'], "zz-safety/{$name}");
        self::assertIsInt($id);

        return $this->made[] = $id;
    }
}

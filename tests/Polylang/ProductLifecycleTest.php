<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Polylang;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Tests\Integration\RestTestCase;

/** Two products saved separately, then linked by the shop owner. Only the older one owns the offer. */
final class ProductLifecycleTest extends RestTestCase
{
    /** @var list<int> */
    private array $posts = [];
    private ?int $room = null;
    private int $original;
    private int $translation;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(\defined('POLYLANG_VERSION'));
        $languages = new WordPressContentLanguages();
        $german = $languages->forLocale('de_DE');
        $english = $languages->forLocale('en_US');
        self::assertNotNull($german);
        self::assertNotNull($english);

        $this->actAs('administrator');
        $created = $this->request('POST', '/stockrooms', ['name' => uniqid('Polylang ')], nonce: true);
        self::assertSame(201, $created->get_status());
        $room = $this->data($created)['id'];
        self::assertIsInt($room);
        $this->room = $room;
        $this->original = $this->product('Hemd', '10', 3, $room);
        $this->translation = $this->product('Shirt', '25', 8, $room);
        self::assertLessThan($this->translation, $this->original);

        $languages->setPostLanguage($this->original, $german);
        $languages->addPostTranslation($this->original, $this->translation, $english);
        $group = ['de' => $this->original, 'en' => $this->translation];
        self::assertEquals($group, $languages->postTranslations($this->original));
        self::assertEquals($group, $languages->postTranslations($this->translation));
    }

    protected function tearDown(): void
    {
        // Clean up each post independently even if the shop got the direction of the link wrong.
        if (isset($this->original, $this->translation) && get_post($this->original) instanceof \WP_Post && get_post($this->translation) instanceof \WP_Post) {
            pll_save_post_translations(['de' => $this->original]);
        }
        foreach (array_reverse($this->posts) as $post) {
            wp_delete_post($post, true);
        }
        if ($this->room !== null) {
            $this->request('DELETE', "/stockrooms/{$this->room}", nonce: true);
        }
        parent::tearDown();
    }

    public function testDeletingTheTranslationLeavesTheOriginalForSale(): void
    {
        wp_delete_post($this->translation, true);
        self::assertNull(get_post($this->translation));
        $this->assertOffer($this->original, '10', 3);
    }

    public function testAnIndependentlyTrashedTranslationStaysInTheTrash(): void
    {
        wp_trash_post($this->translation);
        self::assertSame('trash', get_post_status($this->translation));
        $this->assertOffer($this->original, '10', 3);

        wp_trash_post($this->original);
        self::assertSame('trash', get_post_status($this->original));
        self::assertInstanceOf(\WP_Post::class, wp_untrash_post($this->original));
        self::assertSame('trash', get_post_status($this->translation));
    }

    public function testTheTranslationReturnsWithTheProductInItsPreviousStatus(): void
    {
        wp_trash_post($this->original);
        self::assertSame('trash', get_post_status($this->original));
        self::assertSame('trash', get_post_status($this->translation));

        self::assertInstanceOf(\WP_Post::class, wp_untrash_post($this->original));
        self::assertSame('publish', get_post_status($this->translation));
        self::assertSame($this->original, new WordPressContentLanguages()->postTranslations($this->translation)['de']);
    }

    public function testDeletingTheOriginalRemovesBothPosts(): void
    {
        wp_delete_post($this->original, true);
        self::assertNull(get_post($this->original));
        self::assertNull(get_post($this->translation));
    }

    private function product(string $name, string $price, int $stock, int $room): int
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => $name, 'post_status' => 'publish']);
        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);
        $this->posts[] = $id;
        self::assertSame(200, $this->request('PUT', "/products/{$id}", ['price' => $price], nonce: true)->get_status());
        self::assertSame(200, $this->setStock('product', $id, [$room => $stock])->get_status());
        $this->assertOffer($id, $price, $stock);

        return $id;
    }

    private function assertOffer(int $id, string $price, int $quantity): void
    {
        self::assertSame('publish', get_post_status($id));
        $product = $this->data($this->request('GET', "/products/{$id}"));
        self::assertSame([$id, true, $price], [$product['id'], $product['saved'], $product['price']]);
        $stock = $this->data($this->request('GET', "/stock/product/{$id}"));
        self::assertSame([['stockroom_id' => $this->room, 'quantity' => $quantity]], $stock['levels']);
    }
}

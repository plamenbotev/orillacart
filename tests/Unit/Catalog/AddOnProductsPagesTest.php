<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Application\AddOnProducts;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** The pages of the products an add-on finds reach every one of them, once (PLAN 891). */
final class AddOnProductsPagesTest extends TestCase
{
    public function testAPostThatIsNoProductShortensItsPageAndEndsNothing(): void
    {
        $shop = new TestShop();
        for ($id = 1; $id <= 25; ++$id) {
            $shop->content->add($id, 'Mug ' . $id);
            // Post 24 was never saved as a product.
            if ($id !== 24) {
                $shop->products->save($id, new SaveProduct('5'));
            }
        }
        $products = new AddOnProducts($shop->productRecords, $shop->productTranslations, $shop->catalog, $shop->content, $shop->products, $shop->transactions, $shop->productSafety, $shop->safetyPosts);

        $first = $products->found(words: 'Mug', limit: 10, page: 1);
        self::assertCount(9, $first->products);
        self::assertTrue($first->more, 'one short, and not the last');
        self::assertTrue($products->found(words: 'Mug', limit: 10, page: 2)->more);
        $last = $products->found(words: 'Mug', limit: 10, page: 3);
        self::assertCount(5, $last->products);
        self::assertFalse($last->more);
        self::assertFalse($products->found(words: 'Mug', limit: 25, page: 1)->more, 'a page that holds them all has none after it');
    }

    public function testAProductSaysItsCategoriesWithThoseAboveThemAndItsBrands(): void
    {
        $shop = new TestShop();
        $shop->content->add(1, 'Desk lamp');
        $shop->products->save(1, new SaveProduct('5'));
        $shop->content->terms[1] = ['categories' => [32], 'brands' => [7]];
        $shop->content->parents = [32 => 30];
        $products = new AddOnProducts($shop->productRecords, $shop->productTranslations, $shop->catalog, $shop->content, $shop->products, $shop->transactions, $shop->productSafety, $shop->safetyPosts);

        self::assertSame([[32, 30], [7]], [$products->find(1)?->categoryIds, $products->find(1)?->brandIds]);
    }

    public function testAShopInThreeLanguagesGivesEveryProductOnce(): void
    {
        $shop = new TestShop();
        $shop->contentLanguages->languages = [new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch'), new Language('fr', 'fr_FR', 'Français')];
        // 30 products, each a post in English (the product) and its German and French posts.
        for ($n = 1; $n <= 30; ++$n) {
            $en = $n * 10;
            $shop->content->add($en, 'Mug ' . $n);
            $shop->products->save($en, new SaveProduct('5'));
            $shop->content->add($en + 1, 'Mug de ' . $n);
            $shop->content->add($en + 2, 'Mug fr ' . $n);
            $shop->contentLanguages->translate(['en' => $en, 'de' => $en + 1, 'fr' => $en + 2]);
        }
        $products = new AddOnProducts($shop->productRecords, $shop->productTranslations, $shop->catalog, $shop->content, $shop->products, $shop->transactions, $shop->productSafety, $shop->safetyPosts);

        $ids = [];
        $page = 1;
        do {
            $found = $products->found(words: 'Mug', limit: 10, page: $page++);
            self::assertCount(10, $found->products);
            $ids = [...$ids, ...array_map(static fn($product): int => $product->id, $found->products)];
        } while ($found->more);

        self::assertSame(4, $page, 'three pages of ten');
        self::assertCount(30, array_unique($ids), 'every product, none twice');
    }
}

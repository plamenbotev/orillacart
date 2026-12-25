<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Catalog\CatalogProduct;
use OrillaCart\Extension\Catalog\CatalogQuery;
use OrillaCartExtensions\Packages\Application\ProductMockups;
use OrillaCartExtensions\Tests\Fixtures\Packages\ShopInTests;
use PHPUnit\Framework\TestCase;

/** The made-up products a test or a preview finds: the cases that most often break an extension, always the same (design 93). */
final class ProductMockupsTest extends TestCase
{
    public function testTheyHoldTheCasesThatBreakAnExtension(): void
    {
        $all = ShopInTests::mockups()->list(new CatalogQuery(perPage: 50))->products;

        $has = static fn(\Closure $which): bool => array_any($all, $which);
        self::assertTrue($has(static fn(CatalogProduct $p): bool => $p->regularPrice !== null), 'on sale');
        self::assertTrue($has(static fn(CatalogProduct $p): bool => $p->highestPrice !== null), 'prices from and to');
        self::assertTrue($has(static fn(CatalogProduct $p): bool => !$p->inStock && $p->price !== null), 'sold out');
        self::assertTrue($has(static fn(CatalogProduct $p): bool => $p->onBackorder), 'on backorder');
        self::assertTrue($has(static fn(CatalogProduct $p): bool => $p->price === null), 'a hidden price');
        self::assertTrue($has(static fn(CatalogProduct $p): bool => $p->image === null), 'no picture');
        self::assertTrue($has(static fn(CatalogProduct $p): bool => mb_strlen($p->name) > 100), 'a very long name');
        self::assertTrue($has(static fn(CatalogProduct $p): bool => $p->type === 'virtual'));
    }

    public function testAQueryIsAnsweredFromThem(): void
    {
        $names = static fn(CatalogQuery $query): array => array_column(ShopInTests::mockups()->list($query)->products, 'name');

        self::assertSame(['Wool blanket'], $names(new CatalogQuery(words: 'BLANKET')));
        self::assertSame(['Cotton T-shirt'], $names(new CatalogQuery(priceMax: '20', inStock: true)));
        self::assertCount(2, $names(new CatalogQuery(onSale: true)));
        self::assertSame(['Oak side table', 'Desk lamp'], $names(new CatalogQuery(featured: true, sort: 'price_desc')));
        $second = ShopInTests::mockups()->list(new CatalogQuery(page: 2, perPage: 5));
        self::assertCount(3, $second->products);
        self::assertSame([8, 2], [$second->total, $second->pages]);
    }

    public function testOneIsFoundByItsIdAsItIsListed(): void
    {
        $mockups = ShopInTests::mockups();
        foreach ($mockups->list(new CatalogQuery(perPage: 50))->products as $listed) {
            $found = $mockups->find($listed->id);
            self::assertNotNull($found);
            self::assertSame([$listed->name, $listed->type, $listed->regularPrice, $listed->forSale], [$found->name, $found->type, $found->regularPrice, $found->forSale]);
            self::assertSame($listed->highestPrice !== null, $found->variations !== []);
        }
        self::assertNull($mockups->find(ProductMockups::FIRST - 1));
        self::assertNull($mockups->find(5));
    }
}

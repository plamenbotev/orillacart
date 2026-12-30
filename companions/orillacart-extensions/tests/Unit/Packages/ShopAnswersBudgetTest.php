<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Catalog\AttributeSets;
use OrillaCart\Extension\Catalog\AttributeSetSummary;
use OrillaCart\Extension\Catalog\AttributeSummary;
use OrillaCart\Extension\Catalog\Brands;
use OrillaCart\Extension\Catalog\BrandSummary;
use OrillaCart\Extension\Catalog\Catalog;
use OrillaCart\Extension\Catalog\CatalogPage;
use OrillaCart\Extension\Catalog\CatalogProduct;
use OrillaCart\Extension\Catalog\CatalogQuery;
use OrillaCart\Extension\Catalog\Categories;
use OrillaCart\Extension\Catalog\CategorySummary;
use OrillaCart\Extension\Catalog\Products;
use OrillaCart\Extension\Catalog\ProductsFound;
use OrillaCart\Extension\Catalog\ProductSummary;
use OrillaCart\Extension\Registry;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCartExtensions\Packages\Application\ExtensionLimits;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;
use OrillaCartExtensions\Packages\Application\WhoAsks;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\ShopFunctions;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Packages\ShopInTests;
use OrillaCartExtensions\Tests\Fixtures\Scripting\MarkupInMemory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * PLAN 1176: the shop's answers to an extension's script are the script's to hold. A catalogue far larger than the
 * run's room (a shop's every category, a product with thousands of variations, a page of long names) stops the run
 * with a budget error, counted as it is handed over; the same functions answer a shop of ordinary size. The shop is
 * asked for no more than a page (the limits the functions send), so what it builds is bounded by the query too.
 * PLAN 1187: the categories and attribute sets are read a part at a time, and give a page to a script that asks.
 */
final class ShopAnswersBudgetTest extends TestCase
{
    /** A little more than the run's 16 MB of values, made of many small parts or a few large ones. */
    private const int TOO_MUCH = 18 * 1024 * 1024;

    /** @return iterable<string, array{string, list<mixed>}> */
    public static function reads(): iterable
    {
        yield 'shop.catalog.list' => ['shop.catalog.list', [['per_page' => 24]]];
        yield 'shop.categories.list' => ['shop.categories.list', []];
        yield 'shop.attributes.sets' => ['shop.attributes.sets', []];
        yield 'shop.products.search' => ['shop.products.search', [['limit' => 100]]];
        yield 'shop.products.find' => ['shop.products.find', [1]];
    }

    /** @param list<mixed> $arguments */
    #[DataProvider('reads')]
    public function testACatalogueTooLargeForTheRunStopsIt(string $function, array $arguments): void
    {
        $context = $this->context(self::TOO_MUCH);

        $this->expectException(BudgetExceeded::class);
        $context->call($function, $arguments);
    }

    /** @param list<mixed> $arguments */
    #[DataProvider('reads')]
    public function testAnOrdinaryCatalogueIsAnswered(string $function, array $arguments): void
    {
        self::assertIsArray($this->context(64 * 1024)->call($function, $arguments));
    }

    public function testTheShopIsAskedForAPageAtMost(): void
    {
        $asked = [];
        $context = $this->context(1024, $asked);
        $context->call('shop.products.search', [['limit' => 100]]);
        $context->call('shop.products.search', [['limit' => 100000]]);

        self::assertSame([100, 100], $asked, 'a search asks the shop for a page of 100 at most, whatever the script asked');
    }

    /**
     * A run whose shop answers with about so many bytes, made as the shop would make them: as it reads, within the
     * call. Each answer is a few parts holding long text, so the queries a function counts are not what stops it.
     *
     * @param list<int> $asked the limits the shop was asked for
     */
    private function context(int $bytes, array &$asked = []): Context
    {
        // What earlier tests left is freed now, not during the run, whose room is measured by PHP's memory.
        gc_collect_cycles();
        $text = static fn(): string => str_repeat('a', intdiv($bytes, 4));
        $product = static fn(): ProductSummary => new ProductSummary(1, $text(), 'simple', $text(), '1.00', null, true, null, false, attributes: [new AttributeSummary(1, 'Size', true, [1 => $text(), 2 => $text()])]);

        $catalog = self::createStub(Catalog::class);
        $catalog->method('list')->willReturnCallback(static fn(CatalogQuery $query): CatalogPage => new CatalogPage(
            array_map(static fn(int $id): CatalogProduct => new CatalogProduct($id, $text(), 'simple', '/p/' . $id, null, '1.00', null, null, true, true, true, false, false), range(1, 4)),
            4,
            1,
            1,
            $query->perPage,
        ));
        $categories = self::createStub(Categories::class);
        $categories->method('slice')->willReturnCallback(static fn(int $offset, int $limit): array => array_map(static fn(int $id): CategorySummary => new CategorySummary($id, $text(), 0, $text(), 1), \array_slice(range(1, 2), $offset, $limit)));
        $sets = self::createStub(AttributeSets::class);
        $sets->method('slice')->willReturnCallback(static fn(int $offset, int $limit): array => $offset > 0 ? [] : [new AttributeSetSummary(1, 'Sizes', true, [new AttributeSummary(1, 'Size', true, [1 => $text(), 2 => $text(), 3 => $text(), 4 => $text()])])]);
        $products = self::createStub(Products::class);
        $products->method('find')->willReturnCallback($product);
        $products->method('found')->willReturnCallback(static function (?string $sku, ?string $words, ?int $category, int $limit) use ($product, &$asked): ProductsFound {
            $asked[] = $limit;

            return new ProductsFound([$product()], false);
        });

        return self::shopRun($catalog, $categories, $sets, $products);
    }

    /** @return iterable<string, array{string}> */
    public static function lists(): iterable
    {
        yield 'shop.categories.list' => ['shop.categories.list'];
        yield 'shop.brands.list' => ['shop.brands.list'];
        yield 'shop.attributes.sets' => ['shop.attributes.sets'];
    }

    /**
     * PLAN 1187: a shop with more categories or attribute sets than a run has room for is read a part at a time,
     * and the run stops once what it read outgrows its room: the shop is never asked for all of them at once, nor
     * for every part.
     */
    #[DataProvider('lists')]
    public function testAListFarLargerThanTheRunIsReadInPartsAndStoppedEarly(string $function): void
    {
        $asked = [];
        $context = self::shopRun(...self::endless($asked, 1024));

        try {
            $context->call($function, []);
            self::fail('the run went on past its room');
        } catch (BudgetExceeded) {
        }
        self::assertNotSame([], $asked);
        self::assertLessThanOrEqual(100, max(array_column($asked, 1)), 'the shop is asked for 100 at a time at most');
        // 16 MB of 1 KB names: about 160 parts of 100; the shop holds endless more.
        self::assertLessThan(400, \count($asked), 'the run stops after the parts that outgrew its room');
    }

    /** Without a map the list is all of them as before, read in parts, in its order: categories by path. */
    #[DataProvider('lists')]
    public function testWithoutAMapAllOfThemComeAsAList(string $function): void
    {
        $asked = [];
        $answer = self::shopRun(...self::endless($asked, 10, 230))->call($function, []);

        self::assertIsArray($answer);
        self::assertTrue(array_is_list($answer));
        self::assertCount(230, $answer);
        self::assertSame([[0, 100], [100, 100], [200, 100]], $asked);
        if ($function !== 'shop.attributes.sets') {
            $paths = array_map(static fn(mixed $category): string => \is_array($category) && \is_string($category['path'] ?? null) ? $category['path'] : '', $answer);
            $sorted = $paths;
            sort($sorted, SORT_STRING | SORT_FLAG_CASE);
            self::assertSame($sorted, $paths, 'all of them come by path');
        }
    }

    /** With { limit, page } a script reads a page and learns whether another follows, as a search does. */
    #[DataProvider('lists')]
    public function testAPageSaysWhetherAnotherFollows(string $function): void
    {
        $key = ['shop.categories.list' => 'categories', 'shop.brands.list' => 'brands', 'shop.attributes.sets' => 'sets'][$function];
        $asked = [];
        $run = self::shopRun(...self::endless($asked, 10, 5));

        $first = $run->call($function, [['limit' => 2]]);
        $second = $run->call($function, [['limit' => 2, 'page' => 2]]);
        $last = $run->call($function, [['limit' => 2, 'page' => 3]]);

        self::assertIsArray($first);
        self::assertIsArray($second);
        self::assertIsArray($last);
        self::assertSame([1, 2], self::ids($first[$key]));
        self::assertSame(2, $first['next']);
        self::assertSame([3, 4], self::ids($second[$key]));
        self::assertSame(3, $second['next']);
        self::assertSame([5], self::ids($last[$key]));
        self::assertNull($last['next']);
        self::assertSame([[0, 3], [2, 3], [4, 3]], $asked, 'a page asks the shop for one more than it gives, to know if another follows');
    }

    #[DataProvider('lists')]
    public function testAPageTakesOnlyLimitAndPage(string $function): void
    {
        $asked = [];

        $this->expectException(ScriptError::class);
        self::shopRun(...self::endless($asked, 10, 5))->call($function, [['per_page' => 2]]);
    }

    /** @return list<mixed> the ids of a page's maps */
    private static function ids(mixed $page): array
    {
        self::assertIsArray($page);

        return array_values(array_map(static fn(mixed $item): mixed => \is_array($item) ? $item['id'] ?? null : null, $page));
    }

    /**
     * A shop of so many categories and attribute sets (endless when null), each with a name of so many bytes.
     *
     * @param list<array{int, int}> $asked the offsets and limits the shop was asked for
     *
     * @return array{Catalog, Categories, AttributeSets, Products, Brands}
     */
    private static function endless(array &$asked, int $bytes, ?int $count = null): array
    {
        $ids = static function (int $offset, int $limit) use (&$asked, $count): array {
            $asked[] = [$offset, $limit];

            return $count === null ? range($offset + 1, $offset + $limit) : \array_slice(range(1, $count), $offset, $limit);
        };
        // Names that sort apart from their ids: a path's order is not an id's.
        $name = static fn(int $id): string => str_pad(strrev((string) $id), $bytes, 'x');
        $categories = self::createStub(Categories::class);
        $categories->method('all')->willThrowException(new \LogicException('The whole list is never asked for at once'));
        $categories->method('slice')->willReturnCallback(static fn(int $offset, int $limit): array => array_map(static fn(int $id): CategorySummary => new CategorySummary($id, $name($id), 0, $name($id), 0), $ids($offset, $limit)));
        $brands = self::createStub(Brands::class);
        $brands->method('slice')->willReturnCallback(static fn(int $offset, int $limit): array => array_map(static fn(int $id): BrandSummary => new BrandSummary($id, $name($id), 0, $name($id), 0), $ids($offset, $limit)));
        $sets = self::createStub(AttributeSets::class);
        $sets->method('all')->willThrowException(new \LogicException('The whole list is never asked for at once'));
        $sets->method('slice')->willReturnCallback(static fn(int $offset, int $limit): array => array_map(static fn(int $id): AttributeSetSummary => new AttributeSetSummary($id, $name($id), true, []), $ids($offset, $limit)));

        return [self::createStub(Catalog::class), $categories, $sets, self::createStub(Products::class), $brands];
    }

    private static function shopRun(Catalog $catalog, Categories $categories, AttributeSets $sets, Products $products, ?Brands $brands = null): Context
    {
        $registry = self::createStub(Registry::class);
        $registry->method('catalog')->willReturn($catalog);
        $registry->method('categories')->willReturn($categories);
        $registry->method('attributeSets')->willReturn($sets);
        $registry->method('products')->willReturn($products);
        $registry->method('brands')->willReturn($brands ?? self::createStub(Brands::class));

        $shop = new ShopFunctions(static fn(): Registry => $registry, new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...)), self::createStub(WhoAsks::class)), static fn(): never => throw new \LogicException('Not asked'), new MockClock('2026-12-20 10:00:00'), MarkupInMemory::with(), new FilesUnderTest(), ShopInTests::with());

        return new Context(new HostCatalog([$shop]), new Budget(), new Grant('big', ['products:read']));
    }
}

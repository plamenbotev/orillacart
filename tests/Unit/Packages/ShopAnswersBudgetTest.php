<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Extension\Catalog\AttributeSets;
use OrillaCart\Extension\Catalog\AttributeSetSummary;
use OrillaCart\Extension\Catalog\AttributeSummary;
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
use OrillaCart\Packages\Application\Host\HourlyQuota;
use OrillaCart\Packages\Infrastructure\WordPress\ShopFunctions;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\Budget;
use OrillaCart\Scripting\Application\Dto\Grant;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Domain\BudgetExceeded;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * PLAN 1176: the shop's answers to an extension's script are the script's to hold. A catalogue far larger than the
 * run's room (a shop's every category, a product with thousands of variations, a page of long names) stops the run
 * with a budget error, counted as it is handed over; the same functions answer a shop of ordinary size. The shop is
 * asked for no more than a page (the limits the functions send), so what it builds is bounded by the query too.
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
        $categories->method('all')->willReturnCallback(static fn(): array => array_map(static fn(int $id): CategorySummary => new CategorySummary($id, $text(), 0, $text(), 1), range(1, 2)));
        $sets = self::createStub(AttributeSets::class);
        $sets->method('all')->willReturnCallback(static fn(): array => [new AttributeSetSummary(1, 'Sizes', true, [new AttributeSummary(1, 'Size', true, [1 => $text(), 2 => $text(), 3 => $text(), 4 => $text()])])]);
        $products = self::createStub(Products::class);
        $products->method('find')->willReturnCallback($product);
        $products->method('found')->willReturnCallback(static function (?string $sku, ?string $words, ?int $category, int $limit) use ($product, &$asked): ProductsFound {
            $asked[] = $limit;

            return new ProductsFound([$product()], false);
        });
        $registry = self::createStub(Registry::class);
        $registry->method('catalog')->willReturn($catalog);
        $registry->method('categories')->willReturn($categories);
        $registry->method('attributeSets')->willReturn($sets);
        $registry->method('products')->willReturn($products);

        $shop = new ShopFunctions(static fn(): Registry => $registry, new HourlyQuota(new CountingRateLimiter()), static fn(): never => throw new \LogicException('Not asked'), new MockClock('2026-12-20 10:00:00'));

        return new Context(new HostCatalog([$shop]), new Budget(), new Grant('big', ['products:read']));
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Audit\Application\ChangeLog;
use OrillaCart\Catalog\Application\Dto\ProductPost;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Exchange\Application\ColumnChoice;
use OrillaCart\Exchange\Application\Dto\ChooseColumns;
use OrillaCart\Exchange\Application\ImportProducts;
use OrillaCart\Exchange\Application\ProductColumns;
use OrillaCart\Exchange\Application\ProductImports;
use OrillaCart\Exchange\Application\ProductRows;
use OrillaCart\Exchange\Application\ProductsExport;
use OrillaCart\Exchange\Application\WrittenTexts;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Files\CsvFile;
use OrillaCart\Shared\Users\UserNames;
use OrillaCart\Tests\Fixtures\Audit\InMemoryChangeRecords;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\CountedForgets;
use OrillaCart\Tests\Fixtures\Exchange\EnglishColumnNames;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryExportChoices;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductImports;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductPosts;
use PHPUnit\Framework\TestCase;

/**
 * What the products file exports, imported again, changes nothing (PLAN 1095, 1102): awkward names, terms and
 * amounts included.
 */
final class ProductFileRoundTripTest extends TestCase
{
    public function testAnExportedFileImportedAgainChangesNothing(): void
    {
        $shop = new TestShop();
        $posts = new InMemoryProductPosts($shop->content);
        $columns = new ProductColumns($shop->extensions, $shop->stockrooms, $shop->logger);
        $choice = new ColumnChoice(new InMemoryExportChoices(), new EnglishColumnNames());
        $export = new ProductsExport($columns, $choice, new ProductLookup($shop->productRecords, $shop->content), $shop->products, $posts, $shop->stock, new CountedForgets(), $shop->logger);
        $calendar = new class implements ShopCalendar {
            public function timezone(): \DateTimeZone
            {
                return new \DateTimeZone('UTC');
            }
        };
        $rows = new ProductRows($shop->products, new ProductLookup($shop->productRecords, $shop->content), $posts, $shop->stock, $columns, $calendar, $shop->transactions);
        $records = new InMemoryProductImports();
        // The shop's transactions, as the import's table is: a write outside one is refused (PLAN 1196).
        $records->transactions = $shop->transactions;
        $imports = new ProductImports($records, $columns, $choice, $rows, $posts, $shop->files, $shop->jobs->jobs, $shop->transactions, $shop->clock, $shop->logger, $shop->transactions, self::texts(), new ChangeLog(new InMemoryChangeRecords(), new class implements UserNames {
            public function names(array $ids): array
            {
                return [];
            }
        }, $shop->clock, $shop->transactions));
        $shop->jobs->with(new ImportProducts($imports, $shop->clock));

        $shop->content->add(10, "=Tables & Chairs' \"best\"");
        $shop->products->save(10, new SaveProduct('1299', sku: 'T|1', weight: '2.5'));
        $posts->posts[10] = new ProductPost(
            'private',
            '<p>Oak & ash</p>',
            '',
            [TermNames::path(['Tables & Chairs', 'Big > small']), TermNames::path(['C:\\Desk', 'A | B'])],
            ['Brand | One'],
            ['A | B', 'x\\y', 'plain'],
        );
        $wanted = $posts->posts[10];
        $export->choose(new ChooseColumns(['id', 'name', 'status', 'sku', 'price', 'weight', 'categories', 'brands', 'tags', 'description']));

        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);
        $export->export(new CsvFile($stream, headerIds: true));
        rewind($stream);
        $path = (string) tempnam(sys_get_temp_dir(), 'roundtrip');
        file_put_contents($path, (string) stream_get_contents($stream));
        $view = $imports->upload($path, 'products.csv', 7);
        $imports->start($view->id);
        $done = $imports->import($view->id);

        self::assertSame([[], 1, 0], [$done->errors, $done->updated, $done->failed]);
        self::assertSame([], $posts->changes[10] ?? [], 'the post as it was: the same terms, one tag with a "|" in it');
        self::assertEquals($wanted, $posts->posts[10]);
        $product = $shop->products->product(10);
        self::assertSame(["=Tables & Chairs' \"best\"", '1299', 'T|1', '2.5'], [$product->name, $product->price, $product->sku, $product->weight]);
    }

    /** The texts as an assistant may write them: here, anything but a script. */
    private static function texts(): WrittenTexts
    {
        $texts = self::createStub(WrittenTexts::class);
        $texts->method('written')->willReturnCallback(static fn(string $text): string => str_contains($text, '<script') ? throw new \InvalidArgumentException('A script may not be written.') : $text);

        return $texts;
    }
}

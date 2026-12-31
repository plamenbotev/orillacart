<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Audit\Application\ChangeLog;
use OrillaCart\Catalog\Application\Dto\ProductPost;
use OrillaCart\Catalog\Application\Dto\SaveMaker;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Exchange\Application\ColumnChoice;
use OrillaCart\Exchange\Application\Dto\ChooseColumns;
use OrillaCart\Exchange\Application\Dto\Column;
use OrillaCart\Exchange\Application\ImportProducts;
use OrillaCart\Exchange\Application\NamedGroups;
use OrillaCart\Exchange\Application\ProductColumns;
use OrillaCart\Exchange\Application\ProductImports;
use OrillaCart\Exchange\Application\ProductRows;
use OrillaCart\Exchange\Application\ProductsExport;
use OrillaCart\Exchange\Application\WrittenTexts;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Files\CsvFile;
use OrillaCart\Shipping\Application\Dto\SaveShippingClass;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tests\Fixtures\Audit\InMemoryChangeRecords;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\CountedForgets;
use OrillaCart\Tests\Fixtures\Exchange\EnglishColumnNames;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryExportChoices;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductImports;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductPosts;
use OrillaCart\Tests\Fixtures\Shared\FixedUserNames;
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
        $columns = new ProductColumns($shop->extensions, $shop->stockrooms, $shop->logger, new NamedGroups($shop->taxGroups, $shop->shippingClasses, $shop->makers));
        $choice = new ColumnChoice(new InMemoryExportChoices(), new EnglishColumnNames());
        $export = new ProductsExport($columns, $choice, new ProductLookup($shop->productRecords, $shop->content), $shop->products, $posts, $shop->stock, new CountedForgets(), $shop->logger);
        $calendar = new class implements ShopCalendar {
            public function timezone(): \DateTimeZone
            {
                return new \DateTimeZone('UTC');
            }
        };
        $rows = new ProductRows($shop->products, new ProductLookup($shop->productRecords, $shop->content), $posts, $shop->stock, $columns, $calendar, $shop->transactions, new NamedGroups($shop->taxGroups, $shop->shippingClasses, $shop->makers));
        $records = new InMemoryProductImports();
        // The shop's transactions, as the import's table is: a write outside one is refused (PLAN 1196).
        $records->transactions = $shop->transactions;
        $imports = new ProductImports($records, $columns, $choice, $rows, $posts, $shop->files, $shop->jobs->jobs, $shop->transactions, $shop->clock, $shop->logger, $shop->transactions, self::texts(), new ChangeLog(new InMemoryChangeRecords(), new FixedUserNames([]), $shop->clock, $shop->transactions));
        $shop->jobs->with(new ImportProducts($imports, $shop->clock));

        $shop->content->add(10, "=Tables & Chairs' \"best\"");
        $shop->products->save(10, new SaveProduct('1299', sku: 'T|1', weight: '2.5', taxGroupId: $books = $shop->taxGroups->create(new SaveTaxGroup('Books & maps'))->id, shippingClassId: $bulky = $shop->shippingClasses->create(new SaveShippingClass('Bulky'))->id, priceVisibility: 'hidden', makerId: $acme = $shop->makers->create(new SaveMaker('Acme | Co', '1 Road', 'CN', 'a@example.com'))->id, responsibleId: $acmeEu = $shop->makers->create(new SaveMaker('Acme EU', '1 Weg', 'DE', 'eu@example.com'))->id, safetyExemption: 'antique', customsCode: '0409001000', originCountry: 'BG', customsDescription: 'Oak table, not folding', noBarcode: true));
        $posts->posts[10] = new ProductPost(
            'private',
            '<p>Oak & ash</p>',
            '',
            [TermNames::path(['Tables & Chairs', 'Big > small']), TermNames::path(['C:\\Desk', 'A | B'])],
            ['Brand | One'],
            ['A | B', 'x\\y', 'plain'],
            '4006381333931',
            'MPN\\7',
            "Hot.\nKeep away from children.",
            ['https://shop.test/files/manual.pdf', 'https://shop.test/files/a|b.pdf'],
        );
        $wanted = $posts->posts[10];
        $export->choose(new ChooseColumns(['id', 'name', 'status', 'sku', 'price', 'weight', 'categories', 'brands', 'tags', 'description', 'tax_group', 'shipping_class', 'price_visibility', 'download_limit', 'download_expiry_days', 'gtin', 'mpn', 'no_barcode', 'customs_code', 'origin_country', 'customs_description', 'maker', 'responsible', 'safety_exemption', 'safety_warnings', 'safety_files']));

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
        self::assertSame([$books, $bulky, 'hidden', null, null], [$product->taxGroupId, $product->shippingClassId, $product->priceVisibility, $product->downloadLimit, $product->downloadExpiryDays]);
        self::assertSame([$acme, $acmeEu, 'antique'], [$product->makerId, $product->responsibleId, $product->safetyExemption]);
        self::assertSame(['0409001000', 'BG', 'Oak table, not folding', true], [$product->customsCode, $product->originCountry, $product->customsDescription, $product->noBarcode]);
    }

    /** Whatever is added to a product is in its file, or is left out here with why. */
    public function testEveryFieldOfAProductIsAColumnOrLeftOutOnPurpose(): void
    {
        $shop = new TestShop();
        $columns = array_map(static fn(Column $column): string => $column->id, new ProductColumns($shop->extensions, $shop->stockrooms, $shop->logger, new NamedGroups($shop->taxGroups, $shop->shippingClasses, $shop->makers))->own());
        $leftOut = [
            'setIds' => 'made on the product\'s screen, as its attributes are',
            'attributes' => 'shown in the options column, changed on the product\'s screen',
            'bundle' => 'made on the product\'s screen',
            'updatedAt' => 'no field of the product: what a save is checked against',
        ];
        $written = ['sale' => 'sale_price', 'taxGroupId' => 'tax_group', 'shippingClassId' => 'shipping_class', 'makerId' => 'maker', 'responsibleId' => 'responsible'];
        $missing = [];
        foreach (new \ReflectionMethod(SaveProduct::class, '__construct')->getParameters() as $field) {
            $name = $field->getName();
            $column = $written[$name] ?? strtolower((string) preg_replace('/[A-Z]/', '_$0', $name));
            if (!isset($leftOut[$name]) && !\in_array($column, $columns, true)) {
                $missing[] = $name;
            }
        }

        self::assertSame([], $missing, 'give it a column (ProductColumns, ProductRows), or say above why it has none');
    }

    /** The texts as an assistant may write them: here, anything but a script. */
    private static function texts(): WrittenTexts
    {
        $texts = self::createStub(WrittenTexts::class);
        $texts->method('written')->willReturnCallback(static fn(string $text): string => str_contains($text, '<script') ? throw new \InvalidArgumentException('A script may not be written.') : $text);

        return $texts;
    }
}

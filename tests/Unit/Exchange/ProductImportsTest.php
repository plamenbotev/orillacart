<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Audit\Application\ChangeLog;
use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveMaker;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Exchange\Application\ColumnChoice;
use OrillaCart\Exchange\Application\Dto\ColumnView;
use OrillaCart\Exchange\Application\Dto\ImportView;
use OrillaCart\Exchange\Application\ImportProducts;
use OrillaCart\Exchange\Application\NamedGroups;
use OrillaCart\Exchange\Application\ProductColumns;
use OrillaCart\Exchange\Application\ProductImports;
use OrillaCart\Exchange\Application\ProductRows;
use OrillaCart\Exchange\Application\WrittenTexts;
use OrillaCart\Exchange\Domain\ExchangeRuleViolation;
use OrillaCart\Extension\Catalog\ImportsProductColumn;
use OrillaCart\Extension\Catalog\ProductItem;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tests\Fixtures\Audit\InMemoryChangeRecords;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Exchange\EnglishColumnNames;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryExportChoices;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductImports;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductPosts;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use OrillaCart\Tests\Fixtures\Jobs\Handled;
use OrillaCart\Tests\Fixtures\Shared\FixedUserNames;
use PHPUnit\Framework\TestCase;

final class ProductImportsTest extends TestCase
{
    private InMemoryChangeRecords $changes;
    private TestShop $shop;
    private InMemoryProductPosts $posts;
    private InMemoryProductImports $records;
    private ProductImports $imports;
    private int $sofia;
    private int $plovdiv;
    /** @var array<int, string> */
    private array $barcodes = [];

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->sofia = $this->shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        $this->plovdiv = $this->shop->stockrooms->create(new SaveStockroom('Plovdiv'))->id;
        $this->posts = new InMemoryProductPosts($this->shop->content);
        $this->records = new InMemoryProductImports();
        $this->records->transactions = $this->shop->transactions;
        $columns = new ProductColumns($this->shop->extensions, $this->shop->stockrooms, $this->shop->logger, new NamedGroups($this->shop->taxGroups, $this->shop->shippingClasses, $this->shop->makers));
        $calendar = new class implements ShopCalendar {
            public function timezone(): \DateTimeZone
            {
                return new \DateTimeZone('Europe/Sofia');
            }
        };
        $rows = new ProductRows($this->shop->products, new ProductLookup($this->shop->productRecords, $this->shop->content), $this->posts, $this->shop->stock, $columns, $calendar, $this->shop->transactions, new NamedGroups($this->shop->taxGroups, $this->shop->shippingClasses, $this->shop->makers));
        $this->imports = new ProductImports($this->records, $columns, new ColumnChoice(new InMemoryExportChoices(), new EnglishColumnNames()), $rows, $this->posts, $this->shop->files, $this->shop->jobs->jobs, $this->shop->transactions, $this->shop->clock, $this->shop->logger, $this->shop->transactions, self::texts(), new ChangeLog($this->changes = new InMemoryChangeRecords(), new FixedUserNames([7 => 'Ada']), $this->shop->clock, $this->shop->transactions));
        $this->shop->jobs->with(new ImportProducts($this->imports, $this->shop->clock));
        $barcodes = &$this->barcodes;
        $this->shop->extensions->productColumns[] = new class ($barcodes) implements ImportsProductColumn {
            /** @param array<int, string> $barcodes */
            public function __construct(private array &$barcodes) {}

            public function id(): string
            {
                return 'barcode';
            }

            public function label(): string
            {
                return 'Barcode';
            }

            public function value(ProductItem $item): string
            {
                return $this->barcodes[$item->variationId ?? $item->productId] ?? '';
            }

            public function import(ProductItem $item, string $value): void
            {
                if ($value !== '' && !ctype_digit($value)) {
                    throw new \InvalidArgumentException('a barcode is digits');
                }
                $this->barcodes[$item->variationId ?? $item->productId] = $value;
            }
        };
    }

    public function testTheUploadSaysWhatTheFileChangesBeforeItStarts(): void
    {
        $view = $this->upload("\u{FEFF}id,SKU,price,options,colour,stock_{$this->sofia},barcode\n10,L,30,,red,4,\n\n11,M,40,,blue,,\n");

        self::assertSame(['ready', 2], [$view->status, $view->rows], 'blank rows do not count');
        self::assertSame(['id', 'sku', 'price', "stock_{$this->sofia}", 'barcode'], array_map(static fn(ColumnView $column): string => $column->id, $view->columns));
        self::assertSame(['options', 'colour'], $view->ignored, 'only exported, or unknown');
        self::assertSame(0, $this->shop->jobs->jobs->pending(ImportProducts::TYPE), 'nothing runs before the shop starts it');
    }

    public function testANameTheShopDoesNotHaveIsRefusedNotGuessed(): void
    {
        $this->shop->taxGroups->create(new SaveTaxGroup('Books'));
        $this->shop->taxGroups->create(new SaveTaxGroup('Food'));
        $this->shop->taxGroups->create(new SaveTaxGroup('Food'));

        $view = $this->upload("name,price,tax_group,shipping_class,gtin\nAtlas,3,Books,,4006381333931\nApple,3,Food,,\nChair,3,Furniture,,\nSofa,3,,Bulky,\nLamp,3,,,12-34\n");
        $this->imports->start($view->id);
        $done = $this->imports->import($view->id);

        self::assertSame([1, 4], [$done->created, $done->failed]);
        $said = (string) json_encode($done->errors);
        foreach (['has 2 called', 'none called \\"Furniture', 'none called \\"Bulky', '12, 13 or 14 digits'] as $why) {
            self::assertStringContainsString($why, $said);
        }
    }

    public function testAMakerIsNamedNeverMade(): void
    {
        $acme = $this->shop->makers->create(new SaveMaker('Acme', '1 Road', 'DE', 'acme@example.com'))->id;

        $view = $this->upload("name,sku,price,maker,safety_exemption\nLamp,LAMP,3,Acme,\nChair,CHAIR,3,Acne,\nVase,VASE,3,,because\n");
        $this->imports->start($view->id);
        $done = $this->imports->import($view->id);

        self::assertSame([1, 2], [$done->created, $done->failed]);
        self::assertStringContainsString('Acne', (string) json_encode($done->errors));
        self::assertCount(1, $this->shop->makers->makers());
        $lamp = $this->shop->productRecords->withSku('LAMP');
        self::assertNotNull($lamp);
        self::assertSame($acme, $this->shop->products->product($lamp[0])->makerId);
    }

    public function testRowsUpdateTheirProductsAddNewOnesAndReportWhatTheyRefuse(): void
    {
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', sku: 'LAMP', weight: '2'));
        TestStock::set($this->shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($this->sofia, 4), new SetStockLevel($this->plovdiv, 9)]));
        $this->shop->content->add(11, 'Hoodie');
        $hoodie = $this->shop->products->save(11, new SaveProduct('40', attributes: [new SaveAttribute('Size', [new SaveOption('S')])]));
        $small = $this->shop->products->addVariation(11, new SaveVariation([$hoodie->attributes[0]->options[0]->id], '41', sku: 'HOOD-S'));

        $view = $this->upload(implode("\n", [
            "id,variation_id,sku,name,price,sale_price,weight,status,categories,stock_{$this->sofia},barcode",
            ',,LAMP,,32.50,29,,draft,Lighting > Desk lamps | Gifts,7,123',
            ",{$small->id},HOOD-S,,45,,,,,2,",
            ',,NEW-1,Bulb,3,,0.1,,,5,456',
            '10,,,,lots,,,,,,',
            ',,,Nameless,,,,,,,',
            '11,,,,,,,,,,abc',
        ]) . "\n");
        $this->imports->start($view->id);
        $done = $this->imports->import($view->id);

        self::assertSame(['done', 6, 1, 2, 3], [$done->status, $done->done, $done->created, $done->updated, $done->failed]);
        self::assertSame([
            'Row 5: price: "lots" is not an amount such as 19.90.',
            'Row 6: A new product needs a name and a price.',
            'Row 7: Saved, but Barcode: a barcode is digits',
        ], $done->errors);

        $lamp = $this->shop->products->product(10);
        self::assertSame(['32.5', '29', null, 'LAMP'], [$lamp->price, $lamp->sale?->price, $lamp->weight, $lamp->sku], 'an empty weight clears it; the SKU found the row');
        self::assertEquals([new ProductPostChange(status: 'draft', categories: ['Lighting > Desk lamps', 'Gifts'])], $this->posts->changes[10]);
        self::assertSame([$this->sofia => 7, $this->plovdiv => 9], $this->shop->stock->levelsOf([StockItemRef::product(10)])['product:10'], 'the stockroom the file has no column of stays');
        self::assertSame(['45', 'HOOD-S'], [$this->shop->products->product(11)->variations[0]->price, $this->shop->products->product(11)->variations[0]->sku]);
        self::assertSame([$this->sofia => 2], $this->shop->stock->levelsOf([StockItemRef::variation($small->id)])["variation:{$small->id}"]);
        $bulb = (int) array_key_first($this->posts->authors);
        self::assertSame(['Bulb', '3', 'NEW-1', '0.1'], [$this->shop->products->product($bulb)->name, $this->shop->products->product($bulb)->price, $this->shop->products->product($bulb)->sku, $this->shop->products->product($bulb)->weight]);
        self::assertSame(['123', '456'], [$this->barcodes[10], $this->barcodes[$bulb]]);
        self::assertNull($this->shop->files->path($this->records->find($view->id)?->fileKey() ?? ''), 'the file is deleted once imported');
        $logged = $this->changes->search('imports', null, 0, 50)[0];
        self::assertCount(1, $logged, 'one record for the whole import, however many rows it had');
        self::assertSame("/imports/products/{$view->id}", $logged[0]->path());
        self::assertSame(['status' => 'done', 'rows' => 6, 'created' => 1, 'updated' => 2, 'failed' => 3], array_intersect_key($logged[0]->values(), array_flip(['status', 'rows', 'created', 'updated', 'failed'])));
        self::assertSame($done->errors, $logged[0]->values()['errors']);
    }

    public function testAFileTheAssistantSentIsHeldToWhatItMayWriteAndReadBeforeItStarts(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'import');
        try {
            file_put_contents($path, "name,price,description\nLamp,30,<p>Warm</p>\n\nBulb,3,<script>x</script>\n");
            try {
                $this->imports->upload($path, 'products.csv', 7, written: true);
                self::fail('a script came in with a file');
            } catch (ExchangeRuleViolation $e) {
                self::assertSame('Product row 2, description: A script may not be written.', $e->getMessage());
            }
            file_put_contents($path, "name,price,description\nLamp,30,<p>Warm</p>\n\nBulb,'-3,\n");
            $view = $this->imports->upload($path, 'products.csv', 7, written: true);
        } finally {
            unlink($path);
        }

        [$rows, $mark] = $this->imports->peek($view->id, 1);
        self::assertSame([['name' => 'Lamp', 'price' => '30', 'description' => '<p>Warm</p>']], $rows, 'the first rows, as many as asked for');
        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/D', $mark);
        self::assertSame('-3', $this->imports->peek($view->id, 9)[0][1]['price'], 'read as the import reads it');
        self::assertSame(2, $view->rows);
    }

    public function testAnImportStartsOnceAndAFileWithoutKnownColumnsIsRefused(): void
    {
        $view = $this->upload("sku,price\nX,1\n");
        $this->imports->start($view->id);
        try {
            $this->imports->start($view->id);
            self::fail('started twice');
        } catch (ExchangeRuleViolation $e) {
            self::assertSame('orillacart_import_started', $e->errorCode);
        }

        $this->expectException(ExchangeRuleViolation::class);
        $this->upload("colour,size\nred,M\n");
    }

    public function testBackordersOwedRoundTripAndOnlyTheFilesStockroomsChange(): void
    {
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', sku: 'LAMP', backorders: 'notify'));
        TestStock::set($this->shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($this->sofia, 2), new SetStockLevel($this->plovdiv, 0)]));
        $this->shop->stock->take([StockItemRef::product(10)], 5, backorders: true);
        $levels = $this->shop->stock->levelsOf([StockItemRef::product(10)])['product:10'];
        self::assertNotEmpty($levels);
        $owing = (int) array_search(min($levels), $levels, true);
        $other = $owing === $this->sofia ? $this->plovdiv : $this->sofia;
        self::assertSame(-3, $levels[$owing], 'a stockroom owes backorders');

        $done = $this->imported("id,price,stock_{$owing}\n10,31,-3\n10,32,-1\n");

        self::assertSame([2, 1, 1], [$done->done, $done->updated, $done->failed]);
        self::assertStringStartsWith("Row 3: stock_{$owing}: \"-1\" is below zero", $done->errors[0], 'a changed level below zero is refused');
        self::assertSame([$owing => -3, $other => $levels[$other]], $this->shop->stock->levelsOf([StockItemRef::product(10)])['product:10'], 'what is owed stays, as does the stockroom with no column');
        self::assertSame('31', $this->shop->products->product(10)->price, 'the refused row changed nothing');
    }

    public function testANewProductIsADraftUntilItsDetailsAreSavedAndGoesWhenTheyAreRefused(): void
    {
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', sku: 'LAMP'));

        $done = $this->imported("sku,name,price,status,sale_price,sale_from\nNEW-1,Bulb,3,,2,2030-01-01 00:00\nNEW-2,Cable,4,,x,\nlamp,Lamp,5,,,\n");

        $created = array_keys($this->posts->authors);
        self::assertCount(1, $created, 'the bulb: the cable\'s row was refused before anything was made');
        self::assertSame(['draft'], array_values($this->posts->createdAs), 'made as a draft');
        self::assertEquals([new ProductPostChange(status: 'publish')], $this->posts->changes[$created[0]], 'published once its details were saved');
        self::assertSame(7, $this->posts->authors[$created[0]], 'as the user who uploaded the file');
        self::assertSame('2029-12-31T22:00:00+00:00', $this->shop->products->product($created[0])->sale?->from?->format(\DATE_ATOM), 'a date without an offset is the shop\'s, kept in UTC (PLAN 1143)');
        self::assertSame([3, 1, 1, 1], [$done->done, $done->created, $done->updated, $done->failed]);
        self::assertSame('5', $this->shop->products->product(10)->price, 'the SKU found the product whatever its letter case, as the database does');
    }

    public function testAmountsAreReadInTheWaysTheyAreWrittenAndAnAmbiguousOneIsRefused(): void
    {
        $done = $this->imported("sku,name,price,weight\nA,One,1299,\"1,5\"\nB,Two,\"19,90\",\nC,Three,1.299,\nD,Four,\"1,299\",\nE,Five,\"1.299,00\",\nF,Six,1 299,\nG,Seven,3,\"2,500\"\n");

        $price = fn(string $sku): ?string => ($found = $this->shop->productRecords->withSku($sku)) === null ? null : $this->shop->products->product($found[0])->price;
        self::assertSame(['1299', '19.9', '1.299'], [$price('A'), $price('B'), $price('C')], 'a whole number, a decimal comma, a decimal point');
        self::assertSame([
            'Row 5: price: "1,299" could be a whole number with a thousands separator or a number with a decimal comma. Write it without the separator, such as 1299, or with a decimal point, such as 1.299.',
            'Row 6: price: "1.299,00" is not an amount such as 19.90.',
            'Row 7: price: "1 299" is not an amount such as 19.90.',
            'Row 8: weight: "2,500" could be a whole number with a thousands separator or a number with a decimal comma. Write it without the separator, such as 1299, or with a decimal point, such as 1.299.',
        ], $done->errors, 'read as 1.299 before (PLAN 1095)');
    }

    public function testARowsWritesAreOneTransactionWhoeverImportsIt(): void
    {
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', sku: 'LAMP'));
        $rows = new ProductRows($this->shop->products, new ProductLookup($this->shop->productRecords, $this->shop->content), $this->posts, $this->shop->stock, new ProductColumns($this->shop->extensions, $this->shop->stockrooms, $this->shop->logger, new NamedGroups($this->shop->taxGroups, $this->shop->shippingClasses, $this->shop->makers)), new class implements ShopCalendar {
            public function timezone(): \DateTimeZone
            {
                return new \DateTimeZone('UTC');
            }
        }, $this->shop->transactions, new NamedGroups($this->shop->taxGroups, $this->shop->shippingClasses, $this->shop->makers));
        $before = $this->shop->transactions->outermost;

        $rows->import(['id' => '10', 'price' => '31', 'status' => 'draft', "stock_{$this->sofia}" => '3']);

        self::assertSame(1, $this->shop->transactions->outermost - $before, 'the price, the post and the stock in one: a refusal of the last takes back the first (PLAN 1099)');
        self::assertSame('31', $this->shop->products->product(10)->price);
    }

    public function testRowsAreNumberedByTheFilesLinesAndMalformedOnesRefused(): void
    {
        $done = $this->imported("sku,price\n\n\nX,1,extra\n\"Y\nZ\",nope\nW,1,2,3\n");

        self::assertSame([
            'Row 4: The row has 3 cells; the header names 2 columns.',
            'Row 5: A new product needs a name and a price.',
            'Row 7: The row has 4 cells; the header names 2 columns.',
        ], $done->errors, 'blank lines and line breaks in cells count');
    }

    public function testAFileInWindows1252IsReadAndBytesInNeitherAreRefused(): void
    {
        $done = $this->imported(mb_convert_encoding("sku,name,price\nC-1,Café crème,3\n", 'Windows-1252', 'UTF-8'));
        self::assertSame(1, $done->created);
        self::assertSame('Café crème', $this->shop->products->product((int) array_key_first($this->posts->authors))->name);

        $this->expectException(ExchangeRuleViolation::class);
        $this->upload("sku,name,price\nC-2,\x81\xFF,3\n");
    }

    public function testProgressIsWrittenWithEachRowAndAFailedImportEnds(): void
    {
        $view = $this->upload("sku,name,price\nA,One,1\nB,Two,2\nC,Three,3\n");
        $this->startWithoutJob($view->id);
        $handler = $this->shop->jobs->get(ImportProducts::TYPE);
        $job = static fn(int $attempt): QueuedJob => new QueuedJob('j', 'imports', ImportProducts::TYPE, "import:{$view->id}", ['import' => $view->id], 1, $attempt);
        // Each row's progress is written; the end of the batch is not.
        $this->records->breaks = new \RuntimeException('database gone');
        $this->records->breaksAfter = 3;

        $outcomes = Handled::by($handler, $job(1));
        self::assertSame('retry', $outcomes['j']->kind, 'tried again while attempts last');
        self::assertSame([3, 3], [$this->records->progressed, $this->imports->import($view->id)->created], 'each row written with its own progress');
        self::assertCount(1, $this->records->imports, 'no second record');

        $this->records->breaks = new \RuntimeException('database gone');
        $outcomes = Handled::by($handler, $job(3));
        $failed = $this->imports->import($view->id);
        self::assertSame(['fail', 'failed'], [$outcomes['j']->kind, $failed->status], 'the last attempt ends it');
        self::assertSame(['Row 5: the import stopped here: database gone'], $failed->errors, 'after the rows it imported, none of them again');
        self::assertSame([3, 3], [$failed->done, $failed->created]);
        self::assertNull($this->shop->files->path($this->records->find($view->id)?->fileKey() ?? ''), 'its file goes');
    }

    public function testARunningImportWithNoJobLeftCanBeDiscarded(): void
    {
        $view = $this->upload("sku,price\nX,1\n");
        $this->startWithoutJob($view->id);

        $this->imports->discard($view->id);

        self::assertNull($this->records->find($view->id));
    }

    /**
     * PLAN 1151: a discard inside other work that is rolled back keeps the import and its file; the file goes once
     * the discard is kept. Before, it was deleted right after the import's own transaction.
     */
    public function testADiscardRolledBackKeepsTheImportsFile(): void
    {
        $view = $this->upload("sku,price\nX,1\n");
        $key = $this->records->find($view->id)?->fileKey() ?? '';

        try {
            $this->shop->transactions->run(function () use ($view): never {
                $this->imports->discard($view->id);

                throw new \DomainException('refused');
            });
        } catch (\DomainException) {
        }

        self::assertNotNull($this->shop->files->path($key), 'the file stays with the import the rollback kept');
        $this->shop->transactions->run(fn() => $this->imports->discard($view->id));
        self::assertNull($this->shop->files->path($key));
    }

    private function startWithoutJob(int $id): void
    {
        $import = $this->records->find($id);
        self::assertNotNull($import);
        $import->start();
        $this->shop->transactions->run(fn() => $this->records->save($import));
    }

    public function testTheTextsAreCleanedUnlessTheRequestThatBroughtTheFileMightWriteHtmlAsItIs(): void
    {
        // The job that writes the rows knows the user but not the key they came with, nor its role.
        $this->imported("sku,name,price\nA,One,1\n");
        self::assertSame([true], array_values(array_unique($this->posts->cleaned)), 'cleaned, whoever its user is');

        $this->posts->cleaned = [];
        $path = (string) tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, "sku,name,price\nB,Two,2\n");
        $view = $this->imports->upload($path, 'products.csv', 7, html: true);
        $this->imports->start($view->id);
        $this->imports->import($view->id);
        self::assertSame([false], array_values(array_unique($this->posts->cleaned)), 'as the request that brought it might write');

        $this->posts->cleaned = [];
        file_put_contents($path, "sku,name,price\nC,Three,3\n");
        $view = $this->imports->upload($path, 'products.csv', null, html: true);
        $this->imports->start($view->id);
        $this->imports->import($view->id);
        self::assertSame([true], array_values(array_unique($this->posts->cleaned)), 'nobody\'s file is nobody\'s to leave as it is');
    }

    private function imported(string $csv): ImportView
    {
        $view = $this->upload($csv);
        $this->imports->start($view->id);

        return $this->imports->import($view->id);
    }

    private function upload(string $csv): ImportView
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, $csv);

        return $this->imports->upload($path, 'products.csv', 7);
    }

    public function testEachImportJobIsReportedAsItsBatchIsDoneAndABadOneDoesNotHoldTheOthers(): void
    {
        $first = $this->upload("sku,price\nX,1\n");
        $second = $this->upload("sku,price\nY,2\n");
        $handler = $this->shop->jobs->get(ImportProducts::TYPE);
        $job = static fn(string $id, mixed $import): QueuedJob => new QueuedJob($id, 'imports', ImportProducts::TYPE, null, ['import' => $import], 1, 1);

        $outcomes = Handled::by($handler, $job('first', $first->id), $job('second', $second->id));
        self::assertSame(['first' => 'done', 'second' => 'done'], array_map(static fn(JobOutcome $outcome): string => $outcome->kind, $outcomes), 'neither was started: nothing to go on with');

        $outcomes = Handled::by($handler, $job('third', $first->id), $job('fourth', 'nope'));
        self::assertSame(['third' => 'done', 'fourth' => 'fail'], array_map(static fn(JobOutcome $outcome): string => $outcome->kind, $outcomes), 'the first was settled before the second was looked at');
        self::assertSame('The job names no import.', $outcomes['fourth']->error);
    }

    /** The texts as an assistant may write them: here, anything but a script. */
    private static function texts(): WrittenTexts
    {
        $texts = self::createStub(WrittenTexts::class);
        $texts->method('written')->willReturnCallback(static fn(string $text): string => str_contains($text, '<script') ? throw new \InvalidArgumentException('A script may not be written.') : $text);

        return $texts;
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Application\AttributeNames;
use OrillaCart\Catalog\Application\AttributeTexts;
use OrillaCart\Catalog\Application\AttributeTranslations;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Catalog\Application\OptionTranslations;
use OrillaCart\Catalog\Application\PriceResolver;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Domain\InvalidSelection;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Customers\Infrastructure\GroupsOfShoppers;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Inventory\Application\StockroomService;
use OrillaCart\Inventory\Application\StockService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Shared\Extension\ExtensionFailures;
use OrillaCart\Shipping\Application\ShippingClassService;
use OrillaCart\Tax\Application\TaxGroupService;
use OrillaCart\Tests\Fixtures\Catalog\CatalogIds;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryAttributeSetRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryMakerRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryPriceRuleRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductContent;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductRepository;
use OrillaCart\Tests\Fixtures\Customers\InMemoryCustomerGroupRepository;
use OrillaCart\Tests\Fixtures\Extension\MemoryClosedFailures;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeTranslationService;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockLevelRepository;
use OrillaCart\Tests\Fixtures\Inventory\InMemoryStockroomRepository;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\RecordingDispatcher;
use OrillaCart\Tests\Fixtures\Settings\InMemorySettingsRepository;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryCarrierRepository;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryShippingClassRepository;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxGroupRepository;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxSettingsRepository;
use OrillaCart\Tests\Fixtures\Translations\InMemoryTranslations;
use OrillaCart\Translations\Application\ContentTranslations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ProductQuotesTest extends TestCase
{
    private InMemorySettingsRepository $settings;
    private ProductService $products;
    private StockService $stock;
    private ProductQuotes $quotes;
    private InMemoryProductContent $content;
    private int $stockroom;

    protected function setUp(): void
    {
        $ids = new CatalogIds();
        // One set of the shop's transactions for every store, so a write outside one is refused (PLAN 1190).
        $transactions = new ImmediateTransactions();
        $productRepository = new InMemoryProductRepository($ids);
        $sets = new InMemoryAttributeSetRepository($ids);
        $groups = new InMemoryTaxGroupRepository();
        $classes = new InMemoryShippingClassRepository();
        $carriers = new InMemoryCarrierRepository();
        $stockrooms = new InMemoryStockroomRepository();
        $sets->products = $productRepository;
        $productRepository->sets = $sets;
        $productRepository->transactions = $sets->transactions = $groups->transactions = $classes->transactions = $carriers->transactions = $stockrooms->transactions = $transactions;
        $events = new RecordingDispatcher();
        $this->content = new InMemoryProductContent([10 => ['Mug', true], 20 => ['Hoodie', true], 30 => ['Draft', false]]);
        $taxGroups = new TaxGroupService($groups, new InMemoryTaxSettingsRepository(), new GeographyService(new InMemoryCountryRepository()), $events, $transactions);
        $this->products = new ProductService($productRepository, $sets, $this->content, $taxGroups, new ShippingClassService($classes, $carriers, $events, $transactions), $events, $translations = new ProductTranslations(new FakeContentLanguages([]), $productRepository, $this->content), new AttributeTexts(new ContentTranslations($records = new InMemoryTranslations()->in($transactions)->add(new AttributeTranslations(), new OptionTranslations()), $records, new FakeContentLanguages([]), new FakeLanguages())), $transactions, FakeTranslationService::none(), new \Symfony\Component\Clock\NativeClock(), new Makers(new InMemoryMakerRepository($transactions), $productRepository, $geography = new GeographyService(new InMemoryCountryRepository()), $transactions), $geography);
        $levels = new InMemoryStockLevelRepository($transactions);
        $this->stock = new StockService($levels, $stockrooms, $events, new \Symfony\Component\Clock\NativeClock());
        $this->stockroom = new StockroomService($stockrooms, $levels, $events, $transactions)->create(new SaveStockroom('Sofia'))->id;
        $this->settings = new InMemorySettingsRepository(StoreSettings::defaults());
        $clock = new MockClock('2026-10-17 12:00:00 UTC');
        $this->quotes = new ProductQuotes($productRepository, $this->content, $this->stock, $clock, new SettingsService($this->settings, $events, new GeographyService(new InMemoryCountryRepository()), $transactions, new FakeAuthorization()), new PriceResolver(new InMemoryPriceRuleRepository($transactions), new GroupsOfShoppers(new InMemoryCustomerGroupRepository()), $clock, new FixedExtensions(), new SettingsService($this->settings, $events, new GeographyService(new InMemoryCountryRepository()), $transactions, new FakeAuthorization()), new MemoryLogger(), new ExtensionFailures(new MemoryClosedFailures())), $translations, new AttributeNames(new ContentTranslations($records, $records, new FakeContentLanguages([]), new FakeLanguages())));
    }

    public function testAQuoteHasTheChosenOptionsTheirPriceAndTheStock(): void
    {
        $mug = $this->products->save(10, new SaveProduct('10', sku: 'MUG', weight: '0.3', attributes: [new SaveAttribute('Colour', [new SaveOption('Red'), new SaveOption('Gold', '25')])]));
        $gold = $mug->attributes[0]->options[1]->id;
        TestStock::set($this->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($this->stockroom, 7)]));
        TestStock::set($this->stock, StockItemRef::option($gold), new SetStockLevels([new SetStockLevel($this->stockroom, 2)]));

        $quote = $this->quotes->quote(new QuoteRequest(10, [$gold]));

        self::assertSame([10, null, 'Mug', 'MUG', 'physical', '35', '0.3', 2, true], [$quote->productId, $quote->variationId, $quote->name, $quote->sku, $quote->type, $quote->unitPrice, $quote->weight, $quote->available, $quote->forSale]);
        self::assertSame(['Colour', 'Gold', '25'], [$quote->options[0]->attribute, $quote->options[0]->name, $quote->options[0]->adjustment]);
        self::assertSame(7, $this->quotes->quote(new QuoteRequest(10))->available);
    }

    public function testAVariationIsQuotedWithItsOwnPriceAndStock(): void
    {
        $hoodie = $this->products->save(20, new SaveProduct('40', weight: '1', length: '30', attributes: [new SaveAttribute('Size', [new SaveOption('S'), new SaveOption('M')])]));
        [$small, $medium] = array_map(static fn($option): int => $option->id, $hoodie->attributes[0]->options);
        $variation = $this->products->addVariation(20, new SaveVariation([$medium], '42', sku: 'HOOD-M', weight: '1.25'));
        $this->products->addVariation(20, new SaveVariation([$small], '38', stockMode: 'unavailable'));
        TestStock::set($this->stock, StockItemRef::variation($variation->id), new SetStockLevels([new SetStockLevel($this->stockroom, 0)]));

        $quote = $this->quotes->quote(new QuoteRequest(20, [$medium]));

        self::assertSame([$variation->id, 'Hoodie – M', 'HOOD-M', '42', [], 0, false], [$quote->variationId, $quote->name, $quote->sku, $quote->unitPrice, $quote->options, $quote->available, $quote->forSale]);
        self::assertSame(0, $this->quotes->quote(new QuoteRequest(20, [$small]))->available, 'marked unavailable');
        self::assertSame(['1.25', '30'], [$quote->weight, $quote->length], 'its own weight; the product\'s length, since it has none of its own');
    }

    public function testAProductWhosePriceIsHiddenIsNotSoldOnline(): void
    {
        $this->products->save(10, new SaveProduct('5', stockMode: 'always_available'));
        $this->products->save(20, new SaveProduct('5', stockMode: 'always_available', priceVisibility: 'hidden'));
        self::assertSame([true, false], [$this->quotes->quote(new QuoteRequest(10))->forSale, $this->quotes->quote(new QuoteRequest(20))->forSale]);

        // The shop hides prices: products that follow it stop selling, one that always shows its price sells on.
        $this->settings->save(new StoreSettings(StoreSettings::defaults()->currency, 2, StoreSettings::defaults()->weightUnit, StoreSettings::defaults()->dimensionUnit, hidePrices: true));
        $this->products->save(20, new SaveProduct('5', stockMode: 'always_available', priceVisibility: 'shown'));
        self::assertSame([false, true], [$this->quotes->quote(new QuoteRequest(10))->forSale, $this->quotes->quote(new QuoteRequest(20))->forSale]);
    }

    public function testStockModesAndPublishingDecideWhatIsForSale(): void
    {
        $this->products->save(10, new SaveProduct('1', stockMode: 'always_available'));
        TestStock::set($this->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($this->stockroom, 0)]));
        $this->products->save(30, new SaveProduct('1'));

        self::assertNull($this->quotes->quote(new QuoteRequest(10))->available);
        self::assertTrue($this->quotes->quote(new QuoteRequest(10))->forSale);
        self::assertFalse($this->quotes->quote(new QuoteRequest(30))->forSale, 'a draft');
        $this->products->save(10, new SaveProduct('1', purchasable: false));
        self::assertFalse($this->quotes->quote(new QuoteRequest(10))->forSale, 'not purchasable');
    }

    public function testOnlyWhatTheShopSellsCanBeQuoted(): void
    {
        $this->products->save(10, new SaveProduct('1'));

        $this->expectException(InvalidSelection::class);
        $this->quotes->quote(new QuoteRequest(10, [1]));
    }

    public function testAProductNeverSavedCannotBeQuoted(): void
    {
        $this->expectException(ProductNotFound::class);

        $this->quotes->quote(new QuoteRequest(20));
    }
}

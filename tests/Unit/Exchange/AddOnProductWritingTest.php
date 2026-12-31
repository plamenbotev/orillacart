<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Catalog\Application\AddOnMakers;
use OrillaCart\Catalog\Application\AddOnProducts;
use OrillaCart\Catalog\Application\Dto\AttributeView;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Exchange\Application\AddOnProductWriting;
use OrillaCart\Exchange\Application\NamedGroups;
use OrillaCart\Exchange\Application\ProductColumns;
use OrillaCart\Exchange\Application\ProductRows;
use OrillaCart\Extension\Catalog\AttributeDraft;
use OrillaCart\Extension\Catalog\CustomsSummary;
use OrillaCart\Extension\Catalog\MakerDraft;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Extension\Catalog\SafetySummary;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Validation\CommandChecks;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryProductPosts;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class AddOnProductWritingTest extends TestCase
{
    private TestShop $shop;
    private InMemoryProductPosts $posts;
    private AddOnProductWriting $writing;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->posts = new InMemoryProductPosts($this->shop->content);
        $lookup = new ProductLookup($this->shop->productRecords, $this->shop->content);
        $rows = new ProductRows($this->shop->products, $lookup, $this->posts, $this->shop->stock, new ProductColumns($this->shop->extensions, $this->shop->stockrooms, $this->shop->logger, new NamedGroups($this->shop->taxGroups, $this->shop->shippingClasses, $this->shop->makers)), new class implements ShopCalendar {
            public function timezone(): \DateTimeZone
            {
                return new \DateTimeZone('UTC');
            }
        }, $this->shop->transactions, new NamedGroups($this->shop->taxGroups, $this->shop->shippingClasses, $this->shop->makers));
        $this->writing = new AddOnProductWriting(
            $rows,
            $this->shop->products,
            $this->posts,
            $lookup,
            $this->shop->stockrooms,
            new AddOnProducts($this->shop->productRecords, $this->shop->productTranslations, $this->shop->catalog, $this->shop->content, $this->shop->products, $this->shop->transactions, $this->shop->productSafety, $this->shop->safetyPosts),
            new CommandChecks(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()),
            $this->shop->transactions,
        );
        $this->shop->content->add(10, 'Hoodie');
        $this->shop->products->save(10, new SaveProduct('40', attributes: [new SaveAttribute('Size', [new SaveOption('S')])]));
    }

    public function testARefusedChangeLeavesTheAttributesAsTheyWere(): void
    {
        foreach (['abc', '1,299'] as $price) {
            try {
                $this->writing->change(10, new ProductDraft(price: $price, attributes: [new AttributeDraft('Colour', ['Red'])]));
                self::fail("A price of {$price} is refused.");
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('price', $e->getMessage());
            }

            self::assertSame(['Size'], array_map(static fn(AttributeView $attribute): string => $attribute->name, $this->shop->products->product(10)->attributes), 'saved before the cells were read (PLAN 1099)');
            self::assertSame('40', $this->shop->products->product(10)->price);
        }
    }

    public function testAChangeSavesTheAttributesAndTheCellsTogether(): void
    {
        $before = $this->shop->transactions->outermost;

        $this->writing->change(10, new ProductDraft(price: '42', tags: ['A | B', 'C'], attributes: [new AttributeDraft('Colour', ['Red'])]));

        self::assertSame(1, $this->shop->transactions->outermost - $before, 'one transaction');
        $product = $this->shop->products->product(10);
        self::assertSame(['42', ['Colour']], [$product->price, array_map(static fn(AttributeView $attribute): string => $attribute->name, $product->attributes)], 'the cells did not put back the attributes read before them');
        self::assertSame(['A | B', 'C'], $this->posts->posts[10]->tags, 'a tag with a "|" is one tag (PLAN 1102)');
    }

    public function testAnAddOnAddsAMakerAndNamesItOnAProductWithItsWarnings(): void
    {
        $makers = new AddOnMakers($this->shop->makers, new CommandChecks(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()));
        $importer = $makers->add(new MakerDraft('Importer', '1 Weg', 'DE', 'importer@example.com'));
        $acme = $makers->add(new MakerDraft('Acme', '1 Road', 'CN', 'acme@example.com', $importer->id));
        self::assertSame(['Acme Ltd', '1 Road', $importer->id], [($changed = $makers->change($acme->id, new MakerDraft('Acme Ltd')))->name, $changed->address, $changed->responsibleId], 'what is left out stays');

        $safety = $this->writing->change(10, new ProductDraft(makerId: $acme->id, safetyWarnings: 'Hot.'))->safety;
        self::assertEquals(new SafetySummary($acme->id, $importer->id, null, '', []), $safety);
        self::assertSame('Hot.', $this->posts->posts[10]->warnings, 'kept with its texts; the site gives them back together (ProductSafetyOnTheSiteTest)');
        $safety = $this->writing->change(10, new ProductDraft(makerId: 0, safetyExemption: 'antique'))->safety;
        self::assertEquals(new SafetySummary(null, null, 'antique', '', []), $safety);

        foreach ([fn() => $makers->add(new MakerDraft('Nowhere')), fn() => $makers->change(999, new MakerDraft('Nobody')), fn() => $this->writing->change(10, new ProductDraft(makerId: 999))] as $refused) {
            try {
                $refused();
                self::fail('Refused.');
            } catch (\InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testAnAddOnSaysWhatCustomsIsTold(): void
    {
        $change = new ProductDraft(barcode: '4006381333931', partNumber: 'CH-65', noBarcode: false, customsCode: '850440', originCountry: 'us', customsDescription: 'USB-C charger');
        self::assertEquals(new CustomsSummary('850440', 'US', 'USB-C charger', false), $this->writing->change(10, $change)->customs);
        self::assertSame(['4006381333931', 'CH-65'], [$this->posts->posts[10]->barcode, $this->posts->posts[10]->partNumber]);
        self::assertEquals(new CustomsSummary(null, 'US', 'USB-C charger', true), $this->writing->change(10, new ProductDraft(noBarcode: true, customsCode: ''))->customs);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('4006381333932');
        $this->writing->change(10, new ProductDraft(barcode: '4006381333932'));
    }
}

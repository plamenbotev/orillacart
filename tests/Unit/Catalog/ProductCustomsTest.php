<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Application\Dto\ProductFilter;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveBundle;
use OrillaCart\Catalog\Application\Dto\SaveBundleItem;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Domain\CustomsLack;
use OrillaCart\Catalog\Domain\ProductCriteria;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** What customs is told of a product, and what is missing (design 97, PLAN 1532). */
final class ProductCustomsTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        foreach ([801 => 'Charger', 802 => 'Shirt', 803 => 'Set', 804 => 'E-book'] as $id => $name) {
            $this->shop->content->add($id, $name);
        }
        $this->shop->products->save(801, new SaveProduct('10'));
    }

    public function testAProductSaysAllCustomsAsksOrWhatItLacks(): void
    {
        self::assertSame(CustomsLack::cases(), $this->shop->productCustoms->of(801)->lacks);

        $this->charger();
        $this->shop->content->identifiers[801] = ['barcode' => '4006381333931', 'partNumber' => ''];
        $goods = $this->shop->productCustoms->of(801);
        self::assertSame([[], '850440', 'US', 'USB-C wall charger, 65 W', '0.2', '801', null, '4006381333931', false], [$goods->lacks, $goods->code, $goods->originCountry, $goods->description, $goods->weight, $goods->sellerNumber, $goods->partNumber, $goods->barcode, $goods->noBarcode], 'the barcode is the maker\'s number too');

        $this->shop->content->identifiers[801] = ['barcode' => '', 'partNumber' => 'CH-65'];
        self::assertSame([CustomsLack::Barcode], $this->shop->productCustoms->of(801)->lacks, 'an empty barcode does not say that there is none');
        $this->charger(noBarcode: true);
        self::assertSame([[], true], [$this->shop->productCustoms->of(801)->lacks, $this->shop->productCustoms->of(801)->noBarcode]);
    }

    public function testAVariationHasItsOwnBarcodeAndTheProductsPartNumber(): void
    {
        $shirt = $this->shop->products->save(802, new SaveProduct('25', sku: 'SHIRT', weight: '0.3', attributes: [new SaveAttribute('Size', [new SaveOption('S'), new SaveOption('L')], required: true)], customsCode: '610910', originCountry: 'BG', customsDescription: 'T-shirt, cotton'));
        $this->shop->content->identifiers[802] = ['barcode' => '4006381333931', 'partNumber' => 'TS'];
        $options = $shirt->attributes[0]->options;
        $small = $this->shop->products->addVariation(802, new SaveVariation([$options[0]->id], '25', sku: 'SHIRT-S', barcode: '96385074', partNumber: 'TS-S'))->id;
        self::assertSame([801], $this->shop->productCustoms->lacking(), 'the shirt lacks nothing');
        $large = $this->shop->products->addVariation(802, new SaveVariation([$options[1]->id], '25', weight: '0.4'))->id;

        $told = function (int $variation): array {
            $goods = $this->shop->productCustoms->of(802, $variation);

            return [$goods->sellerNumber, $goods->partNumber, $goods->barcode, $goods->weight, $goods->lacks];
        };
        self::assertSame(['SHIRT-S', 'TS-S', '96385074', '0.3', []], $told($small));
        self::assertSame([(string) $large, 'TS', null, '0.4', [CustomsLack::Barcode]], $told($large), 'the product\'s barcode would name another size');
        self::assertSame([801, 802], $this->shop->productCustoms->lacking());
    }

    public function testTheListFindsWhatIsSentAndLacksSomething(): void
    {
        $this->shop->products->save(803, new SaveProduct('10', bundle: new SaveBundle([new SaveBundleItem(801)])));
        $this->shop->products->save(804, new SaveProduct('10', 'virtual'));
        $filter = new ProductFilter(missing: ProductCriteria::NO_CUSTOMS);

        self::assertSame([801], $this->shop->productFinder->ids($filter), 'a bundle is declared by its parts, and a download is not sent');
        $this->shop->content->add(801, 'Charger', published: false);
        self::assertSame([], $this->shop->productCustoms->lacking(publishedOnly: true));
        $this->charger(noBarcode: true);
        $this->shop->content->identifiers[801] = ['barcode' => '', 'partNumber' => 'CH-65'];
        self::assertSame([], $this->shop->productFinder->ids($filter));
    }

    public function testWhatCannotBeIsRefused(): void
    {
        foreach ([
            'orillacart_invalid_customs_code' => new SaveProduct('10', customsCode: '8504'),
            'orillacart_invalid_origin_country' => new SaveProduct('10', originCountry: 'ZZ'),
            'orillacart_invalid_customs_description' => new SaveProduct('10', customsDescription: str_repeat('x', 101)),
        ] as $code => $refused) {
            try {
                $this->shop->products->save(801, $refused);
                self::fail($code);
            } catch (CatalogRuleViolation $e) {
                self::assertSame($code, $e->errorCode);
            }
        }
        $this->expectException(CatalogRuleViolation::class);
        $this->shop->products->addVariation(801, new SaveVariation([], '10', barcode: '4006381333932'));
    }

    private function charger(bool $noBarcode = false): void
    {
        $this->shop->products->save(801, new SaveProduct('10', weight: '0.2', customsCode: '850440', originCountry: 'US', customsDescription: 'USB-C wall charger, 65 W', noBarcode: $noBarcode));
    }
}

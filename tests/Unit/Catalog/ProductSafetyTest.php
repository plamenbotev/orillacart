<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Application\Dto\SafetyLack;
use OrillaCart\Catalog\Application\Dto\SafetyWords;
use OrillaCart\Catalog\Application\Dto\SaveBundle;
use OrillaCart\Catalog\Application\Dto\SaveBundleItem;
use OrillaCart\Catalog\Application\Dto\SaveMaker;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** Who made a product, who answers for it in the EU, and what is missing (design 96, PLAN 1531). */
final class ProductSafetyTest extends TestCase
{
    private const int LIGHTING = 501;
    private const int LAMPS = 502;
    private const int GARDEN = 503;
    private const int ACME = 601;
    private const int OTHER = 602;

    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->parents[self::LAMPS] = self::LIGHTING;
        foreach ([801, 802, 803, 804, 805, 806] as $id) {
            $this->shop->content->add($id, "Product {$id}");
            $this->shop->products->save($id, new SaveProduct('10'));
            $this->shop->safetyPosts->pictures[] = $id;
        }
    }

    public function testTheProductSaysItsMakerFirstThenItsBrandItsNearestCategoryAndTheShop(): void
    {
        $rest = $this->maker('The shop', 'BG', rest: true);
        $lighting = $this->maker('Lighting GmbH', 'DE', categories: [self::LIGHTING]);
        $lamps = $this->maker('Lamps GmbH', 'DE', categories: [self::LAMPS]);
        $acme = $this->maker('Acme', 'DE', brands: [self::ACME]);
        $own = $this->maker('Own', 'DE');
        $this->file(802, [self::LIGHTING]);
        $this->file(803, [self::LAMPS]);
        $this->file(804, [self::LAMPS], [self::ACME]);
        $this->file(805, [self::LAMPS], [self::ACME]);
        $this->shop->products->save(805, new SaveProduct('10', makerId: $own));

        self::assertSame([[$rest, 'shop'], [$lighting, 'category'], [$lamps, 'category'], [$acme, 'brand'], [$own, 'product']], array_map($this->answer(...), [801, 802, 803, 804, 805]));
        self::assertSame([], $this->ours());
    }

    public function testTwoMakersInOnePlaceAreNoneAndTheShopSaysWhy(): void
    {
        $this->maker('Acme', 'DE', brands: [self::ACME]);
        $this->maker('Other', 'DE', brands: [self::OTHER], categories: [self::GARDEN]);
        $lamps = $this->maker('Lamps GmbH', 'DE', categories: [self::LAMPS]);
        $this->file(801, [], [self::ACME, self::OTHER]);
        $this->file(802, [self::GARDEN, self::LAMPS]);
        $this->file(803, [self::LAMPS]);

        self::assertSame([[null, null], [null, null], [$lamps, 'category'], [null, null]], array_map($this->answer(...), [801, 802, 803, 804]));
        self::assertSame([[SafetyLack::OneMaker], [SafetyLack::OneMaker], [], [SafetyLack::Maker]], array_map(fn(int $id): array => $this->shop->productSafety->of($id)->lacks, [801, 802, 803, 804]));
        self::assertSame([801, 802, 804, 805, 806], $this->ours());
    }

    public function testAMakerOutsideTheEuNeedsSomebodyThereAndTheTwoGoTogether(): void
    {
        $importer = $this->maker('Importer', 'BG');
        $second = $this->maker('Second importer', 'DE');
        $alone = $this->maker('Shenzhen Alone', 'CN');
        $answered = $this->maker('Shenzhen Answered', 'CN', responsible: $importer);
        $this->shop->products->save(801, new SaveProduct('10', makerId: $alone));
        $this->shop->products->save(802, new SaveProduct('10', makerId: $answered));
        $this->shop->products->save(803, new SaveProduct('10', makerId: $answered, responsibleId: $second));
        $this->shop->products->save(804, new SaveProduct('10', makerId: $second));

        self::assertSame([null, $importer, $second, null], array_map(fn(int $id): ?int => $this->shop->productSafety->of($id)->responsible?->id(), [801, 802, 803, 804]));
        self::assertSame([801], array_values(array_intersect($this->ours(), [801, 802, 803, 804])));
        self::assertSame([SafetyLack::Responsible], $this->shop->productSafety->of(801)->lacks);

        // The importer moves out of the EU: nobody there answers for the products any more.
        $this->shop->makers->update($importer, new SaveMaker('Importer', '1 Road', 'US', 'a@example.com'));
        self::assertSame([SafetyLack::Responsible], $this->shop->productSafety->of(802)->lacks);
    }

    public function testPicturesTranslationsAndTheReasonNotCovered(): void
    {
        $this->maker('The shop', 'BG', rest: true);
        $this->shop->safetyPosts->pictures = [802, 803, 804, 805, 806];
        $this->shop->safetyPosts->words[802] = ['' => new SafetyWords('Hot.'), 'de_DE' => new SafetyWords()];
        $this->shop->safetyPosts->words[803] = ['' => new SafetyWords('Hot.'), 'de_DE' => new SafetyWords('Heiß.')];

        self::assertSame([801, 802], $this->ours());
        self::assertSame([[SafetyLack::Picture], [SafetyLack::Translation]], [$this->shop->productSafety->of(801)->lacks, $this->shop->productSafety->of(802)->lacks]);

        $this->shop->products->save(801, new SaveProduct('10', safetyExemption: 'food'));
        $this->shop->products->save(802, new SaveProduct('10', type: 'virtual'));
        self::assertSame([], $this->ours());
        self::assertSame([], $this->shop->productSafety->of(801)->lacks);
    }

    public function testABundleOfOthersProductsNeedsNoMakerOfItsOwn(): void
    {
        $this->shop->products->save(801, new SaveProduct('10', bundle: new SaveBundle([new SaveBundleItem(802)])));

        self::assertNotContains(801, $this->ours());
        self::assertContains(802, $this->ours(), 'its parts are asked themselves');
    }

    public function testWhatAMakerSaysIsChecked(): void
    {
        $abroad = $this->maker('Abroad', 'US');
        $acme = $this->maker('Acme', 'DE', brands: [self::ACME], categories: [self::LAMPS], rest: true);
        $command = static fn(string $contact = 'a@example.com', ?int $responsible = null, ?int $brand = null, ?int $category = null, bool $rest = false): SaveMaker => new SaveMaker('New', '1 Road', 'CN', $contact, $responsible, $brand === null ? [] : [$brand], $category === null ? [] : [$category], $rest);
        $codes = [];
        foreach ([$command('javascript:alert(1)'), $command('https://example.com/" onclick="x'), $command("a@example.com\n"), $command(responsible: $abroad), $command(responsible: 999), $command(brand: self::ACME), $command(category: self::LAMPS), $command(rest: true)] as $index => $refused) {
            try {
                $this->shop->makers->create($refused);
                $codes[$index] = 'taken';
            } catch (CatalogRuleViolation $e) {
                $codes[$index] = $e->errorCode;
            }
        }
        self::assertSame(['orillacart_maker_contact', 'orillacart_maker_contact', 'taken', 'orillacart_responsible_outside_eu', 'orillacart_unknown_maker', 'orillacart_brand_has_a_maker', 'orillacart_category_has_a_maker', 'orillacart_rest_has_a_maker'], $codes, 'a line break after the address is trimmed');

        $this->shop->makers->update($acme, new SaveMaker('Acme', '1 Road', 'DE', 'a@example.com', brandIds: [self::ACME], makesTheRest: true));
        self::assertSame(['Abroad', 'Acme', 'New'], array_column($this->shop->makers->makers(), 'name'), 'what it makes itself is no other\'s');
    }

    public function testAMakerInUseStays(): void
    {
        $importer = $this->maker('Importer', 'BG');
        $abroad = $this->maker('Abroad', 'CN', responsible: $importer);
        $this->shop->products->save(801, new SaveProduct('10', makerId: $abroad));
        foreach ([$importer, $abroad] as $id) {
            try {
                $this->shop->makers->delete($id);
                self::fail('deleted');
            } catch (CatalogRuleViolation $e) {
                self::assertSame('orillacart_maker_in_use', $e->errorCode);
            }
        }
        $this->shop->products->save(801, new SaveProduct('10'));
        $this->shop->makers->delete($abroad);
        $this->shop->makers->delete($importer);
        self::assertSame([], $this->shop->makers->makers());
    }

    /**
     * @param list<int> $brands
     * @param list<int> $categories
     */
    private function maker(string $name, string $country, ?int $responsible = null, array $brands = [], array $categories = [], bool $rest = false): int
    {
        return $this->shop->makers->create(new SaveMaker($name, '1 Road', $country, 'a@example.com', $responsible, $brands, $categories, $rest))->id;
    }

    /**
     * @param list<int> $categories
     * @param list<int> $brands
     */
    private function file(int $id, array $categories, array $brands = []): void
    {
        $this->shop->content->terms[$id] = ['categories' => $categories, 'brands' => $brands];
    }

    /** @return array{?int, ?string} */
    private function answer(int $id): array
    {
        $safety = $this->shop->productSafety->of($id);

        return [$safety->maker?->id(), $safety->from];
    }

    /** @return list<int> what the list finds of this test's products, the same as asking each */
    private function ours(): array
    {
        $ours = [801, 802, 803, 804, 805, 806];
        $each = array_values(array_filter($ours, fn(int $id): bool => $this->shop->productSafety->of($id)->lacks !== []));
        self::assertSame($each, array_values(array_intersect($this->shop->productSafety->lacking(), $ours)), 'the list and the product say the same');

        return $each;
    }
}

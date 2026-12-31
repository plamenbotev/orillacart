<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\AttributeDraft;
use OrillaCart\Catalog\Domain\AttributeOption;
use OrillaCart\Catalog\Domain\AttributeSet;
use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\Bundle;
use OrillaCart\Catalog\Domain\BundleItem;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Domain\OptionDraft;
use OrillaCart\Catalog\Domain\PriceVisibility;
use OrillaCart\Catalog\Domain\Pricing;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductCriteria;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Catalog\Domain\SafetyExemption;
use OrillaCart\Catalog\Domain\Sale;
use OrillaCart\Catalog\Domain\StockMode;
use OrillaCart\Catalog\Domain\VariationDetails;
use OrillaCart\Shared\Domain\MeasureConversion;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of products does, MySQL's and the tests' alike (PLAN 1160): what a missing product gives, the
 * finds by id, variation and SKU the shop leans on, SKUs found and kept unique as the database's _ci collation
 * compares them, the lists in the order callers page through, the attribute options found as the database finds
 * them, the add-ons' marks, and the writes and locked reads that need a transaction; the bundles, the highest low
 * stock threshold, the list's every criterion, every attribute set's options whether a product uses the set or not,
 * and the measures converted for the whole catalog (PLAN 1191). The real side shares its tables with the site's
 * products: each run takes ids from a block far above any post's, and names and SKUs that start with ZZPC and its
 * own tag, so it finds only what it made; the conversion, which changes every product, runs in a transaction that
 * is rolled back, so the site's products are left as they were.
 */
abstract class ProductRepositoryContract extends TestCase
{
    /** The first of the run's ids, of products and variations alike: a hundred from it are the run's. */
    private int $first = 0;
    /** The run's own SKUs and attribute names start with it. */
    private string $tag = '';

    abstract protected function products(): ProductRepository;

    /** The attribute sets, kept where the products are: the products' sets and their options are theirs. */
    abstract protected function sets(): AttributeSetRepository;

    /** The id of a maker that is there: a product names no other. */
    abstract protected function maker(): int;

    /**
     * Runs the work as the shop does: in a transaction.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: what the side holds in memory is read again from where it keeps it. */
    abstract protected function forget(): void;

    protected function setUp(): void
    {
        $this->first = random_int(20_000_000, 21_000_000) * 100;
        $this->tag = 'ZZPC' . strtoupper(bin2hex(random_bytes(3)));
    }

    /** The first id of the run's block of a hundred, for the real side to take away what it made. */
    protected function firstId(): int
    {
        return $this->first;
    }

    /** What the run's SKUs, attribute names and sets' names start with, for the real side to take away what it made. */
    protected function tag(): string
    {
        return $this->tag;
    }

    public function testAMissingProductIsNone(): void
    {
        $products = $this->products();
        $kept = $this->saved($this->product(0));
        $this->forget();

        self::assertNull($products->find($this->id(1)), 'a product that is not there');
        self::assertNull($products->findByVariation($this->id(50)), 'a variation that is not there');
        self::assertSame($kept->id(), $products->find($kept->id())?->id());
        self::assertSame([], $products->findMany([]), 'nothing asked for');
        self::assertSame([], $products->existing([]));
        self::assertSame([$kept->id()], self::idsOf($products->findMany([$this->id(1), $kept->id(), $kept->id()])), 'the ones there, each once');
        self::assertSame([$kept->id()], $products->existing([$this->id(1), $kept->id(), $kept->id()]), 'each once');
        self::assertNull($this->inTransaction(fn(): ?string => $products->lockedUpdatedAt($this->id(1))), 'no row to lock');
    }

    public function testAVariationLeadsToItsProduct(): void
    {
        $products = $this->products();
        $product = $this->varied($this->product(0, 'SHIRT'), [50 => ['SHIRT-S', StockMode::Tracked], 51 => [null, StockMode::Tracked]]);
        $this->forget();

        self::assertSame($product->id(), $products->findByVariation($this->id(51))?->id());
        self::assertSame([$this->id(50), $this->id(51)], array_map(static fn($variation): int => $variation->id(), $products->find($product->id())?->variations() ?? []), 'by id');
    }

    public function testASkuIsFoundAsTheDatabaseComparesIt(): void
    {
        $products = $this->products();
        $cafe = $this->varied($this->product(0, 'CAFÉ'), [50 => ['CAFÉ-LARGE', StockMode::Tracked]]);
        $this->forget();

        self::assertSame([$cafe->id(), null], $products->withSku($this->tag . 'CAFÉ'), 'by its SKU');
        self::assertSame([$cafe->id(), null], $products->withSku(strtolower($this->tag) . 'café'), 'letter case aside');
        self::assertSame([$cafe->id(), null], $products->withSku($this->tag . 'CAFE'), 'accents aside, as _ci compares');
        self::assertSame([$cafe->id(), $this->id(50)], $products->withSku($this->tag . 'cafe-large'), 'a variation\'s, with its product');
        self::assertNull($products->withSku($this->tag . 'NONE'), 'a SKU nobody has');

        self::assertTrue($products->isSkuTaken($this->tag . 'cafe'), 'taken, as the database compares');
        self::assertFalse($products->isSkuTaken($this->tag . 'CAFÉ', $cafe->id()), 'not by the product itself');
        self::assertTrue($products->isSkuTaken($this->tag . 'CAFÉ-LARGE', $cafe->id()), 'a variation\'s is not its product\'s own');
        self::assertFalse($products->isSkuTaken($this->tag . 'CAFÉ-LARGE', $cafe->id(), $this->id(50)), 'nor the variation\'s itself');
        self::assertFalse($products->isSkuTaken($this->tag . 'FREE'));
    }

    public function testTwoProductsNeverShareASku(): void
    {
        $this->saved($this->product(0, 'TWICE'));

        $this->expectException(CatalogRuleViolation::class);
        $this->saved($this->product(1, 'twíce'));
    }

    public function testAVariationNeverTakesAnotherProductsSku(): void
    {
        $this->saved($this->product(0, 'TAKEN'));

        $this->expectException(CatalogRuleViolation::class);
        $this->varied($this->product(1, 'OTHER'), [50 => ['taken', StockMode::Tracked]]);
    }

    public function testTheSkuSearchFindsAPartLetterCaseAndAccentsAside(): void
    {
        $products = $this->products();
        $plain = $this->saved($this->product(0, 'MUG-BLUE'));
        $varied = $this->varied($this->product(1, 'TEE'), [50 => ['TEE-BLUÉ', StockMode::Tracked], 51 => ['TEE-RED', StockMode::Tracked]]);
        $this->saved($this->product(2, 'CAP_RED'));
        $this->forget();

        self::assertSame([], $this->own($products->idsWithSku(strtolower($this->tag) . '%')), 'a wildcard is a character searched for: none has it');
        self::assertSame([$plain->id(), $varied->id()], $this->own($products->idsWithSku('-blue')), 'by the product\'s or a variation\'s, each product once');
        self::assertSame([$varied->id()], $this->own($products->idsWithSku(strtolower($this->tag) . 'tée')), 'letter case and accents aside');
        self::assertSame([$this->id(2)], $this->own($products->idsWithSku($this->tag . 'CAP_')), 'an underscore is one too');
        self::assertSame([], $this->own($products->idsWithSku($this->tag . 'C_P')));
    }

    public function testIdsComeInAscendingOrderAfterTheOneGiven(): void
    {
        $products = $this->products();
        foreach ([3, 0, 2] as $n) {
            $this->saved($this->product($n));
        }
        $this->forget();

        self::assertSame([$this->id(0), $this->id(2)], $products->ids($this->id(0) - 1, 2), 'the first page');
        self::assertSame([$this->id(3)], $this->own($products->ids($this->id(2), 2)), 'the next, from after the last');
        self::assertSame([$this->id(0), $this->id(2)], self::sorted($products->existing([$this->id(2), $this->id(1), $this->id(0)])));
    }

    public function testWhatIsSoldIsListedByProductThenVariation(): void
    {
        $products = $this->products();
        $this->varied($this->product(1, null, StockMode::Unavailable), [51 => [null, StockMode::AlwaysAvailable]]);
        $this->varied($this->product(0), [54 => [null, StockMode::Tracked], 53 => [null, StockMode::AlwaysAvailable]]);
        $this->saved($this->product(2, null, StockMode::AlwaysAvailable));
        $this->forget();

        $own = array_values(array_filter($products->stockedItems(), fn(array $item): bool => $item['product'] >= $this->first && $item['product'] < $this->first + 100));
        self::assertSame([
            ['product' => $this->id(0), 'variation' => $this->id(53), 'mode' => StockMode::AlwaysAvailable],
            ['product' => $this->id(0), 'variation' => $this->id(54), 'mode' => StockMode::Tracked],
            ['product' => $this->id(1), 'variation' => $this->id(51), 'mode' => StockMode::Unavailable],
            ['product' => $this->id(2), 'variation' => null, 'mode' => StockMode::AlwaysAvailable],
        ], $own, 'by product, then variation; a variation of a product not available is not either');
    }

    public function testAttributeOptionsAreFoundAsTheDatabaseFindsThem(): void
    {
        $products = $this->products();
        $shirt = $this->varied($this->product(1), [50 => [null, StockMode::Tracked]]);
        $mug = $this->varied($this->product(0), [51 => [null, StockMode::Tracked]], ['Klein', 'Groß']);
        $this->forget();
        [$small, $medium, $large] = $this->optionIds($shirt);
        [$klein, $gross] = $this->optionIds($mug);

        [$found, $total] = $products->options(strtolower($this->tag), 0, 10);
        self::assertSame(5, $total, 'every option of the run\'s attributes, letter case aside');
        self::assertSame([$klein, $gross, $small, $medium, $large], array_map(static fn(AttributeOption $option): int => $option->id(), $found), 'by product, then attribute and option in their order');
        $named = static fn(string $text): array => array_values(array_intersect(array_map(static fn(AttributeOption $option): int => $option->id(), $products->options($text, 0, 10_000)[0]), [$klein, $gross, $small, $medium, $large]));
        self::assertSame([$gross], $named('GROẞ'), 'by an option\'s own name, letter case aside');
        self::assertSame([], $named('gross'), 'LIKE compares letter by letter: "ß" is not "ss" there, as it is for "="');
        self::assertSame([$medium, $large], array_map(static fn(AttributeOption $option): int => $option->id(), $products->options(strtolower($this->tag), 3, 10)[0]), 'a page from the offset');
        self::assertSame([$klein], array_map(static fn(AttributeOption $option): int => $option->id(), $products->options(strtolower($this->tag), 0, 1)[0]), 'as many as asked for');

        self::assertSame([$small], array_map(static fn(AttributeOption $option): int => $option->id(), $products->optionsWithIds([$small, 2_000_000_000])), 'the ones there');
        self::assertSame([$shirt->id()], $products->idsOfferingOption($medium), 'its product\'s');
        self::assertSame([], $products->idsOfferingOption(2_000_000_000));
        self::assertTrue($products->isAnyOptionUsedByVariations([$small]));
        self::assertFalse($products->isAnyOptionUsedByVariations([$medium]), 'no variation uses it');
        self::assertFalse($products->isAnyOptionUsedByVariations([]));
        self::assertSame([$this->tag . ' Size'], array_values(array_filter($products->attributeNames(), fn(string $name): bool => str_starts_with($name, $this->tag))), 'each name once');
    }

    public function testAnAddOnsMarkIsKeptOnceAndGoesWithItsProduct(): void
    {
        $products = $this->products();
        $product = $this->saved($this->product(0));
        $this->saved($this->product(1));

        self::assertFalse($this->inTransaction(fn(): bool => $products->mark($this->id(2), 'zzpc_listed')), 'no product to mark');
        self::assertTrue($this->inTransaction(static fn(): bool => $products->mark($product->id(), 'zzpc_listed')));
        self::assertTrue($this->inTransaction(static fn(): bool => $products->mark($product->id(), 'zzpc_listed')), 'marked again, nothing changes');
        self::assertTrue($products->isMarked($product->id(), 'zzpc_listed'));
        self::assertFalse($products->isMarked($this->id(1), 'zzpc_listed'));
        self::assertSame([$product->id()], $this->own($products->idsMatching(new ProductCriteria(new \DateTimeImmutable('2030-01-01 00:00:00 UTC'), addOnMark: 'zzpc_listed'))));
        $this->inTransaction(static fn() => $products->unmark($product->id(), 'zzpc_listed'));
        self::assertFalse($products->isMarked($product->id(), 'zzpc_listed'), 'unmarked once is unmarked');

        $this->inTransaction(static fn() => $products->mark($product->id(), 'zzpc_listed'));
        $this->inTransaction(static fn() => $products->remove($product));
        $this->forget();
        self::assertNull($products->find($product->id()));
        self::assertFalse($products->isMarked($product->id(), 'zzpc_listed'), 'the mark went with its product');
    }

    public function testAMarkIsWrittenInATransaction(): void
    {
        $products = $this->products();
        $product = $this->saved($this->product(0));
        $this->inTransaction(static fn() => $products->mark($product->id(), 'zzpc_kept'));
        $refused = 0;
        foreach ([static fn() => $products->mark($product->id(), 'zzpc_listed'), static fn() => $products->unmark($product->id(), 'zzpc_kept')] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused, 'a mark written or taken away outside a transaction is refused');
        self::assertFalse($products->isMarked($product->id(), 'zzpc_listed'), 'nothing written');
        self::assertTrue($products->isMarked($product->id(), 'zzpc_kept'), 'nothing taken away');
    }

    public function testCountsAndShippingClassesFollowTheProductsDetails(): void
    {
        $products = $this->products();
        $group = random_int(1_500_000_000, 2_000_000_000);
        $this->saved($this->product(0, details: ['taxGroupId' => $group, 'shippingClassId' => $group]));
        $this->saved($this->product(1, details: ['taxGroupId' => $group]));
        $this->saved($this->product(2, details: ['shippingClassId' => $group + 1]));

        self::assertSame(2, $products->countTaxedBy($group));
        $this->inTransaction(static fn() => $products->forgetShippingClass($group));
        $this->forget();
        self::assertNull($products->find($this->id(0))?->details()->shippingClassId, 'left the class');
        self::assertSame($group + 1, $products->find($this->id(2))?->details()->shippingClassId, 'another class kept');
    }

    public function testTheProductsTheSafetyRulesAskAboutAndThoseThatNameAMaker(): void
    {
        $products = $this->products();
        $maker = $this->maker();
        $this->saved($this->product(0, details: ['makerId' => $maker]));
        $this->saved($this->product(1, details: ['responsibleId' => $maker]));
        $this->saved($this->product(2));
        $this->saved($this->product(3, details: ['type' => ProductType::Virtual]));
        $this->saved($this->product(4, details: ['makerId' => $maker, 'safetyExemption' => SafetyExemption::Food]));
        $this->saved($this->bundle(5, [0], Bundle::SUM));
        $this->forget();

        self::assertSame(3, $products->countNamingMaker($maker), 'as the maker or the responsible person, not covered ones too');
        self::assertSame([
            ['id' => $this->id(0), 'maker' => $maker, 'responsible' => null, 'bundle' => false],
            ['id' => $this->id(1), 'maker' => null, 'responsible' => $maker, 'bundle' => false],
            ['id' => $this->id(2), 'maker' => null, 'responsible' => null, 'bundle' => false],
            ['id' => $this->id(5), 'maker' => null, 'responsible' => null, 'bundle' => true],
        ], array_values(array_filter($products->underSafetyRules(), fn(array $one): bool => $this->own([$one['id']]) !== [])), 'neither what is not sent nor what the rules do not cover');
        self::assertSame(SafetyExemption::Food, $products->find($this->id(4))?->details()->safetyExemption);
    }

    public function testWhatCustomsIsToldOfEveryProductSentAndItsVariations(): void
    {
        $products = $this->products();
        $told = ['weight' => '1', 'customsCode' => '0409001000', 'originCountry' => 'BG', 'customsDescription' => 'Honey', 'noBarcode' => true];
        $this->saved($this->product(0, details: $told));
        $varied = $this->product(1);
        $sizes = $this->set('Honey', 'Jar', ['S', 'L']);
        $this->savedSet($sizes);
        $varied->replaceAttributes([], [$sizes]);
        [$small, $large] = array_map(static fn(AttributeOption $option): int => $option->id(), $sizes->ownAttributes()[0]->options());
        $varied->addVariation($this->id(50), new VariationDetails([$small], new Pricing(Money::of('12')), weight: '0.3', barcode: '96385074', partNumber: 'P-S'));
        $varied->addVariation($this->id(51), new VariationDetails([$large], new Pricing(Money::of('12'))));
        $this->saved($varied);
        $this->saved($this->product(2, details: ['type' => ProductType::Virtual]));
        $this->saved($this->bundle(3, [0], Bundle::SUM));
        $this->forget();

        $found = array_values(array_filter($products->goodsForCustoms(), fn(array $one): bool => $this->own([$one['id']]) !== []));
        self::assertSame([$this->id(0), $this->id(1)], array_column($found, 'id'), 'neither what is not sent nor a bundle, which is its parts');
        self::assertSame(['0409001000', 'BG', 'Honey', true, 1.0, []], [$found[0]['code'], $found[0]['origin'], $found[0]['description'], $found[0]['noBarcode'], (float) $found[0]['weight'], $found[0]['variations']]);
        self::assertSame([null, null, null, false, null], [$found[1]['code'], $found[1]['origin'], $found[1]['description'], $found[1]['noBarcode'], $found[1]['weight']]);
        self::assertSame([['96385074', 'P-S', 0.3], [null, null, 0.0]], array_map(static fn(array $one): array => [$one['barcode'], $one['partNumber'], (float) $one['weight']], $found[1]['variations']));
        self::assertSame(['0409001000', '96385074'], [$products->find($this->id(0))?->details()->customsCode, $products->find($this->id(1))?->variations()[0]->barcode()]);
    }

    public function testALockedReadNeedsATransaction(): void
    {
        $products = $this->products();
        $product = $this->saved($this->product(0));
        $this->forget();

        self::assertSame($product->updatedAt(), $this->inTransaction(static fn(): ?string => $products->lockedUpdatedAt($product->id())), 'locked in one: when it was saved');
        $this->expectException(\Throwable::class);
        $products->lockedUpdatedAt($product->id());
    }

    /** A product is saved and removed in one of the shop's transactions only, as the real store flushes (PLAN 1149). */
    public function testAWriteNeedsATransaction(): void
    {
        $products = $this->products();
        $class = random_int(1_500_000_000, 2_000_000_000);
        $kept = $this->saved($this->product(0, details: ['shippingClassId' => $class]));
        $refused = 0;
        foreach ([fn() => $products->save($this->product(1)), static fn() => $products->remove($kept), static fn() => $products->forgetShippingClass($class)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
            $this->forget();
        }

        self::assertSame(3, $refused, 'a save, a removal and a class forgotten outside a transaction are refused');
        self::assertNull($products->find($this->id(1)), 'the refused save kept nothing');
        self::assertSame($class, $products->find($kept->id())?->details()->shippingClassId, 'the refused removal took nothing away, nor the class forgotten');
    }

    public function testConvertingMeasuresScalesEveryProductAndVariationAsOneProductIsScaled(): void
    {
        $products = $this->products();
        $measured = fn(): Product => $this->product(0, details: ['weight' => '1.5', 'length' => '10', 'height' => '2.25']);
        $product = $measured();
        $product->replaceAttributes([new AttributeDraft(null, $this->tag . ' Size', [new OptionDraft(null, 'S', Money::zero()), new OptionDraft(null, 'M', Money::zero())])], []);
        $this->saved($product);
        [$small, $medium] = $this->optionIds($product);
        $product->addVariation($this->id(50), new VariationDetails([$small], new Pricing(Money::of('12')), weight: '0.333', width: '7'));
        $product->addVariation($this->id(51), new VariationDetails([$medium], new Pricing(Money::of('12'))));
        $this->saved($product);
        $this->saved($this->product(1));
        $this->forget();
        $loaded = $products->find($this->id(0));
        $before = $products->find($this->id(1))?->updatedAt();
        $at = new \DateTimeImmutable('2031-01-01 10:00:00 UTC');
        // As one product is converted (Product::measuredIn()): by the shop's one rule, shown without trailing zeros.
        $weight = static fn(string $value): string => rtrim(rtrim((string) MeasureConversion::scaled($value, 0.453592), '0'), '.');
        $length = static fn(string $value): string => rtrim(rtrim((string) MeasureConversion::scaled($value, 0.393701), '0'), '.');
        $measures = static fn(?Product $of): array => [
            $of?->details()->weight, $of?->details()->length, $of?->details()->width, $of?->details()->height,
            ...array_merge([], ...array_map(static fn($each): array => [$each->weight(), $each->length(), $each->width(), $each->height()], $of?->variations() ?? [])),
        ];

        // Run in a transaction that is rolled back: on the real side, every product of the site is converted.
        $seen = $this->rolledBack(function () use ($products, $at, $loaded, $measures): array {
            $products->convertMeasures(0.453592, 0.393701, $at);
            $kept = $measures($loaded);
            $this->forget();

            return [$kept, $measures($products->find($this->id(0))), $products->find($this->id(1))?->updatedAt(), $measures($products->find($this->id(1)))];
        });

        $expected = [$weight('1.5'), $length('10'), null, $length('2.25'), $weight('0.333'), null, $length('7'), null, null, null, null, null];
        self::assertSame($expected, $seen[1], 'the product\'s and each variation\'s, as one product is converted; none stays none');
        self::assertSame($expected, $seen[0], 'a copy loaded before is read again, not kept in the old unit');
        self::assertNotNull($before);
        self::assertSame(Product::stamp((int) $at->format('Uu')), $seen[2], 'every product moves to when it changed, one without measures too');
        self::assertSame([null, null, null, null], $seen[3]);
    }

    public function testBundlesAreListedAndFoundByWhatTheyHold(): void
    {
        $products = $this->products();
        $this->saved($this->product(0));
        $this->saved($this->product(1));
        $this->saved($this->bundle(2, [0], Bundle::FIXED, StockMode::AlwaysAvailable));
        $this->saved($this->bundle(3, [1, 0], Bundle::SUM));
        $this->forget();

        $own = array_values(array_filter($products->bundles(), fn(array $row): bool => $row['product'] >= $this->first && $row['product'] < $this->first + 100));
        self::assertSame([
            [$this->id(2), StockMode::AlwaysAvailable, Bundle::FIXED, [$this->id(0)]],
            [$this->id(3), StockMode::Tracked, Bundle::SUM, [$this->id(1), $this->id(0)]],
        ], array_map(static fn(array $row): array => [$row['product'], $row['mode'], $row['bundle']->pricing, array_map(static fn(BundleItem $item): int => $item->productId, $row['bundle']->items)], $own), 'by id, each with its own stock mode and its items');
        self::assertSame([$this->id(2), $this->id(3)], $products->bundlesHolding([$this->id(0)]), 'in ascending order');
        self::assertSame([$this->id(3)], $products->bundlesHolding([$this->id(1), $this->id(1)]));
        self::assertSame([], $products->bundlesHolding([$this->id(2)]), 'a bundle no bundle holds');
        self::assertSame([], $products->bundlesHolding([]));
    }

    public function testTheHighestLowStockThresholdIsAProductsOrAVariations(): void
    {
        $products = $this->products();
        // Above any the site's products have: the highest of the database is the run's.
        $high = 2_100_000_000 + random_int(0, 1_000_000);
        $this->saved($this->product(0, details: ['lowStockThreshold' => $high + 5]));
        $this->varied($this->product(1, details: ['lowStockThreshold' => 3]), [50 => [null, StockMode::Tracked]]);
        self::assertSame($high + 5, $products->highestLowStockThreshold(), 'a product\'s');

        $varied = $this->product(2);
        $varied->replaceAttributes([new AttributeDraft(null, $this->tag . ' Size', [new OptionDraft(null, 'S', Money::zero())])], []);
        $this->saved($varied);
        $varied->addVariation($this->id(60), new VariationDetails($this->optionIds($varied), new Pricing(Money::of('12')), lowStockThreshold: $high + 9));
        $this->saved($varied);
        $this->forget();

        self::assertSame($high + 9, $products->highestLowStockThreshold(), 'a variation\'s');
    }

    public function testTheListIsNarrowedByEveryCriterion(): void
    {
        $products = $this->products();
        $class = random_int(1_500_000_000, 2_000_000_000);
        $now = new \DateTimeImmutable('2026-12-20 12:00:00 UTC');
        $this->saved($this->product(0, 'MUG', details: ['weight' => '1', 'featured' => true, 'shippingClassId' => $class]));
        $this->saved($this->product(1, null, details: ['type' => ProductType::Virtual, 'price' => '0', 'purchasable' => false, 'visibility' => PriceVisibility::Hidden]));
        $this->saved($this->product(2, 'LAMP', details: ['price' => '20', 'sale' => new Sale(Money::of('8'), new \DateTimeImmutable('2026-12-01 00:00:00 UTC'), new \DateTimeImmutable('2027-01-01 00:00:00 UTC')), 'visibility' => PriceVisibility::Shown]));
        $this->varied($this->product(3, 'TEE'), [50 => ['TEE-S', StockMode::Tracked], 51 => [null, StockMode::Tracked]]);
        $this->saved($this->bundle(4, [0], Bundle::FIXED, sku: 'SET'));
        $download = $this->product(5, 'EBOOK', details: ['type' => ProductType::Virtual]);
        $download->addDownload('book.pdf', bin2hex(random_bytes(16)), 'application/pdf', 1024);
        $this->saved($download);
        $this->saved($this->bundle(6, [5], Bundle::SUM, sku: 'PACK', price: '0'));
        $this->forget();
        $matching = fn(ProductCriteria $criteria): array => $this->own($products->idsMatching($criteria));
        $ids = fn(int ...$n): array => array_map($this->id(...), $n);

        self::assertSame($ids(0, 1, 2, 3, 4, 5, 6), $matching(new ProductCriteria(now: $now)), 'nothing narrows: every one');
        self::assertSame($ids(0, 2, 3, 4, 6), $matching(new ProductCriteria(kind: ProductCriteria::SHIPS, now: $now)));
        self::assertSame($ids(1, 5), $matching(new ProductCriteria(kind: ProductCriteria::DOES_NOT_SHIP, now: $now)));
        self::assertSame($ids(3), $matching(new ProductCriteria(kind: ProductCriteria::WITH_VARIATIONS, now: $now)));
        self::assertSame($ids(4, 6), $matching(new ProductCriteria(kind: ProductCriteria::BUNDLE, now: $now)));
        self::assertSame($ids(5), $matching(new ProductCriteria(kind: ProductCriteria::WITH_DOWNLOADS, now: $now)));
        self::assertSame($ids(0), $matching(new ProductCriteria(shown: ProductCriteria::FEATURED, now: $now)));
        self::assertSame($ids(1), $matching(new ProductCriteria(shown: ProductCriteria::NOT_PURCHASABLE, now: $now)));
        self::assertSame($ids(2), $matching(new ProductCriteria(shown: ProductCriteria::ON_SALE, now: $now)), 'a sale running now');
        self::assertSame([], $matching(new ProductCriteria(shown: ProductCriteria::ON_SALE, now: new \DateTimeImmutable('2027-02-01 00:00:00 UTC'))), 'nor once it ended');
        self::assertSame($ids(1), $matching(new ProductCriteria(shown: ProductCriteria::PRICE_HIDDEN, now: $now)), 'hidden by the product');
        self::assertSame($ids(0, 1, 3, 4, 5, 6), $matching(new ProductCriteria(shown: ProductCriteria::PRICE_HIDDEN, shopHidesPrices: true, now: $now)), 'and by the shop, but the one that shows it');
        self::assertSame($ids(0, 3, 4, 5), $matching(new ProductCriteria(minPrice: Money::of('9'), now: $now)), 'by what is charged now: a sale\'s price, a variation\'s');
        self::assertSame($ids(1, 2, 6), $matching(new ProductCriteria(maxPrice: Money::of('9'), now: $now)));
        self::assertSame($ids(2, 6), $matching(new ProductCriteria(kind: ProductCriteria::SHIPS, maxPrice: Money::of('9'), now: $now)), 'every criterion narrows');
        self::assertSame($ids(0), $matching(new ProductCriteria(shippingClass: $class, now: $now)));
        self::assertSame($ids(1, 2, 3, 4, 5, 6), $matching(new ProductCriteria(shippingClass: 0, now: $now)), 'none');
        self::assertSame($ids(1, 3), $matching(new ProductCriteria(missing: ProductCriteria::NO_SKU, now: $now)), 'the product\'s or a variation\'s');
        self::assertSame($ids(1), $matching(new ProductCriteria(missing: ProductCriteria::NO_PRICE, now: $now)), 'a bundle priced by its items has none to miss');
        self::assertSame($ids(2, 3), $matching(new ProductCriteria(missing: ProductCriteria::NO_WEIGHT, now: $now)), 'a product that ships, not a bundle');
    }

    public function testEverySetsOptionsAreFoundWhetherAProductUsesTheSetOrNot(): void
    {
        $products = $this->products();
        $unused = $this->savedSet($this->set('Unused', 'Finish', ['Matte', 'Gloss']));
        $idle = $this->savedSet($this->set('Idle', 'Colour', ['Red'], false));
        $sized = $this->savedSet($this->set('Sized', 'Size', ['S', 'M']));
        $withIdle = $this->product(0);
        $withIdle->replaceAttributes([], [$idle]);
        $this->saved($withIdle);
        $withSized = $this->product(1);
        $withSized->replaceAttributes([], [$sized]);
        $this->saved($withSized);
        $small = $sized->ownAttributes()[0]->options()[0]->id();
        $withSized->addVariation($this->id(50), new VariationDetails([$small], new Pricing(Money::of('12'))));
        $this->saved($withSized);
        $this->forget();
        $optionIds = static fn(AttributeSet $set): array => array_map(static fn(AttributeOption $option): int => $option->id(), $set->ownAttributes()[0]->options());

        [$found, $total] = $products->options($this->tag . ' Unused', 0, 10);
        self::assertSame([2, $optionIds($unused)], [$total, array_map(static fn(AttributeOption $option): int => $option->id(), $found)], 'a set no product uses');
        self::assertSame($optionIds($idle), array_map(static fn(AttributeOption $option): int => $option->id(), $products->options($this->tag . ' Idle', 0, 10)[0]), 'and an inactive one');
        self::assertSame($optionIds($unused), array_map(static fn(AttributeOption $option): int => $option->id(), $products->optionsWithIds($optionIds($unused))));
        self::assertSame([$this->tag . ' Colour', $this->tag . ' Finish', $this->tag . ' Size'], array_values(array_filter($products->attributeNames(), fn(string $name): bool => str_starts_with($name, $this->tag))), 'every set\'s attributes\' names');
        self::assertSame([$this->id(0)], $products->idsOfferingOption($optionIds($idle)[0]), 'the products using its set, active or not');
        self::assertSame([], $products->idsOfferingOption($optionIds($unused)[0]));
        self::assertSame([$this->id(0)], $this->own($products->idsMatching(new ProductCriteria(new \DateTimeImmutable('2030-01-01 00:00:00 UTC'), attributeSet: $idle->id()))));
        self::assertSame([], $this->own($products->idsMatching(new ProductCriteria(new \DateTimeImmutable('2030-01-01 00:00:00 UTC'), attributeSet: $unused->id()))));
        self::assertTrue($products->isSetUsedByVariations($sized), 'a variation of a product using it has its option');
        self::assertFalse($products->isSetUsedByVariations($idle), 'used, but by no variation');
        self::assertFalse($products->isSetUsedByVariations($unused));
    }

    /** The n-th of the run's ids. */
    protected function id(int $n): int
    {
        return $this->first + $n;
    }

    /**
     * @param array{taxGroupId?: int, shippingClassId?: int, type?: ProductType, price?: string, sale?: Sale, purchasable?: bool, featured?: bool, visibility?: PriceVisibility, weight?: string, length?: string, height?: string, lowStockThreshold?: int, makerId?: int, responsibleId?: int, safetyExemption?: SafetyExemption, customsCode?: string, originCountry?: string, customsDescription?: string, noBarcode?: bool} $details
     */
    private function product(int $n, ?string $sku = null, StockMode $stock = StockMode::Tracked, array $details = []): Product
    {
        return new Product($this->id($n), new ProductDetails(
            $details['type'] ?? ProductType::Physical,
            new Pricing(Money::of($details['price'] ?? '10'), $details['sale'] ?? null),
            $sku === null ? null : $this->tag . $sku,
            taxGroupId: $details['taxGroupId'] ?? null,
            stockMode: $stock,
            purchasable: $details['purchasable'] ?? true,
            featured: $details['featured'] ?? false,
            weight: $details['weight'] ?? null,
            length: $details['length'] ?? null,
            height: $details['height'] ?? null,
            priceVisibility: $details['visibility'] ?? PriceVisibility::Shop,
            shippingClassId: $details['shippingClassId'] ?? null,
            lowStockThreshold: $details['lowStockThreshold'] ?? null,
            makerId: $details['makerId'] ?? null,
            responsibleId: $details['responsibleId'] ?? null,
            safetyExemption: $details['safetyExemption'] ?? null,
            customsCode: $details['customsCode'] ?? null,
            originCountry: $details['originCountry'] ?? null,
            customsDescription: $details['customsDescription'] ?? null,
            noBarcode: $details['noBarcode'] ?? false,
        ));
    }

    /**
     * A bundle of the run's n-th products, one of each.
     *
     * @param list<int> $items
     */
    private function bundle(int $n, array $items, string $pricing, StockMode $stock = StockMode::Tracked, ?string $sku = null, string $price = '10'): Product
    {
        $bundle = $this->product($n, $sku, $stock, ['price' => $price]);
        $bundle->makeBundle(new Bundle(array_map(fn(int $item): BundleItem => new BundleItem($this->id($item), [], 1), $items), $pricing));

        return $bundle;
    }

    /**
     * A set of the run's, with one attribute of its own.
     *
     * @param list<string> $options
     */
    private function set(string $name, string $attribute, array $options, bool $active = true): AttributeSet
    {
        $set = new AttributeSet($this->tag . ' ' . $name, $active);
        $set->replaceAttributes([new AttributeDraft(null, $this->tag . ' ' . $attribute, array_map(static fn(string $option): OptionDraft => new OptionDraft(null, $option, Money::zero()), $options))]);

        return $set;
    }

    private function savedSet(AttributeSet $set): AttributeSet
    {
        $sets = $this->sets();
        $this->inTransaction(static fn() => $sets->save($set));

        return $set;
    }

    /**
     * Runs the work in a transaction that is rolled back once it is done, and gives what it saw.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function rolledBack(\Closure $work): mixed
    {
        $seen = null;
        $undone = new \RuntimeException('Rolled back, as the contract asks.');
        try {
            $this->inTransaction(static function () use ($work, &$seen, $undone): never {
                $seen = $work();

                throw $undone;
            });
        } catch (\RuntimeException $e) {
            if ($e !== $undone) {
                throw $e;
            }
        }
        $this->forget();

        /** @var T $seen */
        return $seen;
    }

    /**
     * The product saved with an attribute of its own, then with its variations, each of one option of it, the first
     * option the first variation's: as the shop makes them, the options have their ids only once saved.
     *
     * @param array<int, array{?string, StockMode}> $variations by the n of their ids: the SKU after the run's tag, and the mode
     * @param list<string>                          $names      the attribute's options, at least one a variation
     */
    private function varied(Product $product, array $variations, array $names = ['Small', 'Medium', 'Large']): Product
    {
        $product->replaceAttributes([new AttributeDraft(null, $this->tag . ' Size', array_map(static fn(string $name): OptionDraft => new OptionDraft(null, $name, Money::zero()), $names))], []);
        $this->saved($product);
        $options = $this->optionIds($product);
        $next = 0;
        foreach ($variations as $n => [$sku, $mode]) {
            $product->addVariation($this->id($n), new VariationDetails([$options[$next++]], new Pricing(Money::of('12')), $sku === null ? null : $this->tag . $sku, $mode));
        }

        return $this->saved($product);
    }

    /** @return list<int> the options of the product's own attribute, in their order */
    private function optionIds(Product $product): array
    {
        return array_map(static fn(AttributeOption $option): int => $option->id(), $product->attributes()[0]->options());
    }

    private function saved(Product $product): Product
    {
        $products = $this->products();
        $this->inTransaction(static fn() => $products->save($product));

        return $product;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int> the run's own, in ascending order
     */
    private function own(array $ids): array
    {
        return self::sorted(array_values(array_filter($ids, fn(int $id): bool => $id >= $this->first && $id < $this->first + 100)));
    }

    /**
     * @param list<Product> $products
     *
     * @return list<int>
     */
    private static function idsOf(array $products): array
    {
        return array_map(static fn(Product $product): int => $product->id(), $products);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}

<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\AttributeDraft;
use OrillaCart\Catalog\Domain\AttributeOption;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Domain\OptionDraft;
use OrillaCart\Catalog\Domain\Pricing;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductCriteria;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Catalog\Domain\StockMode;
use OrillaCart\Catalog\Domain\VariationDetails;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of products does, MySQL's and the tests' alike (PLAN 1160): what a missing product gives, the
 * finds by id, variation and SKU the shop leans on, SKUs found and kept unique as the database's _ci collation
 * compares them, the lists in the order callers page through, the attribute options found as the database finds
 * them, the add-ons' marks, and the writes and locked reads that need a transaction. The real side shares its
 * tables with the site's products: each run takes ids from a block far above any post's, and names and SKUs that
 * start with ZZPC and its own tag, so it finds only what it made.
 */
abstract class ProductRepositoryContract extends TestCase
{
    /** The first of the run's ids, of products and variations alike: a hundred from it are the run's. */
    private int $first = 0;
    /** The run's own SKUs and attribute names start with it. */
    private string $tag = '';

    abstract protected function products(): ProductRepository;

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
        self::assertSame([$product->id()], $this->own($products->idsMatching(new ProductCriteria(addOnMark: 'zzpc_listed'))));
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

    /** The n-th of the run's ids. */
    protected function id(int $n): int
    {
        return $this->first + $n;
    }

    /**
     * @param array{taxGroupId?: int, shippingClassId?: int} $details
     */
    private function product(int $n, ?string $sku = null, StockMode $stock = StockMode::Tracked, array $details = []): Product
    {
        return new Product($this->id($n), new ProductDetails(
            ProductType::Physical,
            new Pricing(Money::of('10')),
            $sku === null ? null : $this->tag . $sku,
            taxGroupId: $details['taxGroupId'] ?? null,
            stockMode: $stock,
            shippingClassId: $details['shippingClassId'] ?? null,
        ));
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

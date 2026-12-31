<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

interface ProductRepository
{
    public function find(int $id): ?Product;

    /**
     * Which of the post ids are products: have the shop's details, as a translation's post has not.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function existing(array $ids): array;

    /**
     * @param list<int> $ids
     *
     * @return list<Product> the ones that exist, in no particular order
     */
    public function findMany(array $ids): array;

    /**
     * The product or variation whose SKU is this one, as the database tells SKUs apart (letter case aside, as
     * its unique index does); SKUs are unique across both.
     *
     * @return array{int, ?int}|null its product's id, and the variation's for a variation
     */
    public function withSku(string $sku): ?array;

    /**
     * Products whose SKU, or one of whose variations' SKU, contains the text.
     *
     * @return list<int>
     */
    public function idsWithSku(string $text): array;

    /**
     * Attribute options, of sets and of products, whose own, attribute's or set's name contains the text.
     *
     * @return array{list<AttributeOption>, int} a page of them by owner, attribute and position, and how many match in all
     */
    public function options(?string $text, int $offset, int $limit): array;

    /**
     * Ids of products with commerce details, in ascending order, from after the given id.
     *
     * @return list<int>
     */
    public function ids(int $afterId, int $limit): array;

    /**
     * Ids of the products that offer this attribute option: its product's, or those of the products using its set.
     *
     * @return list<int>
     */
    public function idsOfferingOption(int $optionId): array;

    /**
     * @return list<int> ids of the products the attribute set is assigned to
     */
    public function idsUsingSet(int $setId): array;

    /**
     * @return list<string> the names attributes of products and sets use, each once, by name
     */
    public function attributeNames(): array;

    /** The product a variation belongs to. */
    public function findByVariation(int $variationId): ?Product;

    /**
     * The attribute options with the ids, with their attributes; those that do not exist are left out.
     *
     * @param list<int> $ids
     *
     * @return list<AttributeOption>
     */
    public function optionsWithIds(array $ids): array;

    /**
     * Ids of the products that meet every criterion given, in ascending order.
     *
     * @return list<int>
     */
    public function idsMatching(ProductCriteria $criteria): array;

    /**
     * What each product's stock rests on, bundles left out (their items' stock is theirs): a product with
     * variations sells its variations, each with its own stock mode (none while the product is not available); one
     * without sells itself.
     *
     * @return list<array{product: int, variation: ?int, mode: StockMode}>
     */
    public function stockedItems(): array;

    /**
     * The bundles, with their own stock modes: their stock is their items'.
     *
     * @return list<array{product: int, mode: StockMode, bundle: Bundle}> by id
     */
    public function bundles(): array;

    /**
     * Marks the product for an add-on's filter; marking it again changes nothing.
     *
     * @return bool false when the product has no commerce details
     */
    public function mark(int $productId, string $mark): bool;

    public function unmark(int $productId, string $mark): void;

    public function isMarked(int $productId, string $mark): bool;

    /** The highest low stock threshold a product or variation has; null when none has one. */
    public function highestLowStockThreshold(): ?int;

    /**
     * Ids of the bundles holding any of the products, found without loading every bundle.
     *
     * @param list<int> $productIds
     *
     * @return list<int>
     */
    public function bundlesHolding(array $productIds): array;

    /** How many products the tax group taxes (bundles and variations take their product's). */
    public function countTaxedBy(int $taxGroupId): int;

    /** How many products name the maker themselves, as their maker or their responsible person. */
    public function countNamingMaker(int $makerId): int;

    /**
     * The products the EU's product safety rules may ask about: those sent to customers that say no reason why the
     * rules do not cover them, with the maker and the responsible person each names itself.
     *
     * @return list<array{id: int, maker: ?int, responsible: ?int, bundle: bool}> by id
     */
    public function underSafetyRules(): array;

    /**
     * What customs is told of the products sent to customers, bundles aside, with what each of their variations says itself.
     *
     * @return list<array{id: int, code: ?string, origin: ?string, description: ?string, weight: ?string, noBarcode: bool, variations: list<array{weight: ?string, barcode: ?string, partNumber: ?string}>}> by id, variations too
     */
    public function goodsForCustoms(): array;

    /**
     * Saves the product with its attributes and variations; new ones have their ids afterwards.
     */
    public function save(Product $product): void;

    public function remove(Product $product): void;

    /**
     * Locks the product's row until the transaction it runs in ends, and says when its details were last saved
     * (Product::updatedAt()) as the database has it now; null for a product whose details were never saved.
     */
    public function lockedUpdatedAt(int $id): ?string;

    /** The products in this shipping class leave it. */
    public function forgetShippingClass(int $shippingClassId): void;

    /**
     * The shop measures in other units now: every product's and variation's weight and sides multiplied by the
     * factors, to four decimals, as Product::measuredIn() does, each product saved at $at. Runs inside the
     * transaction that changes the unit, in a few statements however large the catalog (PLAN 1136).
     */
    public function convertMeasures(float $weightFactor, float $lengthFactor, \DateTimeImmutable $at): void;

    /**
     * Whether a product or variation other than the given ones has this SKU.
     */
    public function isSkuTaken(string $sku, ?int $exceptProductId = null, ?int $exceptVariationId = null): bool;

    /**
     * Whether any product's variation uses one of these options.
     *
     * @param list<int> $optionIds
     */
    public function isAnyOptionUsedByVariations(array $optionIds): bool;

    /**
     * Whether any product with variations uses the set.
     */
    public function isSetUsedByVariations(AttributeSet $set): bool;
}

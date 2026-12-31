<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\AttributeView;
use OrillaCart\Catalog\Application\Dto\ProductView;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveBundle;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Catalog\Application\Dto\VariationView;
use OrillaCart\Catalog\Domain\Attribute;
use OrillaCart\Catalog\Domain\AttributeOption;
use OrillaCart\Catalog\Domain\AttributeSet;
use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\Backorders;
use OrillaCart\Catalog\Domain\Bundle;
use OrillaCart\Catalog\Domain\BundleItem;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Domain\Event\CatalogItemsRemoved;
use OrillaCart\Catalog\Domain\Event\DownloadRemoved;
use OrillaCart\Catalog\Domain\Event\ProductChanged;
use OrillaCart\Catalog\Domain\Event\ProductDeleting;
use OrillaCart\Catalog\Domain\PriceVisibility;
use OrillaCart\Catalog\Domain\Pricing;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Catalog\Domain\SafetyExemption;
use OrillaCart\Catalog\Domain\StockMode;
use OrillaCart\Catalog\Domain\Variation;
use OrillaCart\Catalog\Domain\VariationDetails;
use OrillaCart\Catalog\Domain\VariationNotFound;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\TranslationPackages;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Use cases for a product's commerce details, as the product editor runs them.
 */
final readonly class ProductService
{
    public function __construct(
        private ProductRepository $products,
        private AttributeSetRepository $sets,
        private ProductContent $content,
        private TaxGroups $taxGroups,
        private ShippingClasses $shippingClasses,
        private EventDispatcherInterface $events,
        private ProductTranslations $translations,
        private AttributeTexts $texts,
        private Transactions $transactions,
        private TranslationPackages $packages,
        private ClockInterface $clock,
        private Makers $makers,
        private GeographyService $geography,
    ) {}

    /**
     * @throws ProductNotFound when there is no product post with this id
     */
    public function product(int $id): ProductView
    {
        $id = $this->translations->original($id);
        $name = $this->name($id);
        $product = $this->products->find($id);

        return $product === null ? ProductView::unsaved($id, $name) : ProductView::fromProduct($product, $name, $this->itemName(...), $this->texts->of($product->attributes()));
    }

    /**
     * Creates or replaces the product's commerce details, own attributes and attribute sets. With the updatedAt it
     * was loaded with (or with $asLoaded, which takes a missing one for "never saved"), a product saved since is
     * refused, under its row's lock, and nothing changes; without, the save goes over whatever is there.
     *
     * @throws ProductNotFound         when there is no product post with this id
     * @throws ProductChangedMeanwhile when it was saved since it was loaded
     * @throws CatalogRuleViolation
     */
    public function save(int $id, SaveProduct $command, bool $asLoaded = false): ProductView
    {
        $id = $this->translations->original($id);

        $name = $this->name($id);
        [$product] = $this->transactions->run(function () use ($id, $command, $asLoaded): array {
            // Checked before anything changes: the product loaded meanwhile stays as the database has it.
            if (($asLoaded || $command->updatedAt !== null) && $this->products->lockedUpdatedAt($id) !== $command->updatedAt) {
                throw new ProductChangedMeanwhile($id);
            }

            $saved = $this->saveDetails($id, $command);
            // What other areas kept of the options removed goes with them, or stays with them (PLAN 1159).
            if ($saved[1] !== []) {
                $this->events->dispatch(new CatalogItemsRemoved(optionIds: $saved[1]));
            }

            return $saved;
        });
        $this->packages->changed(ProductAttributePackages::KIND, $id);

        $this->events->dispatch(new ProductChanged($id));

        return ProductView::fromProduct($product, $name, $this->itemName(...), $this->texts->of($product->attributes()));
    }

    /**
     * @return array{Product, list<int>} the product saved, and the ids of the options it no longer has
     *
     * @throws CatalogRuleViolation
     */
    private function saveDetails(int $id, SaveProduct $command): array
    {
        if ($command->sku !== null && $this->products->isSkuTaken($command->sku, exceptProductId: $id)) {
            throw new CatalogRuleViolation('Another product or variation has the SKU "%s".', 'orillacart_duplicate_sku', values: [$command->sku]);
        }
        if ($command->taxGroupId !== null && !$this->taxGroups->exists($command->taxGroupId)) {
            throw new CatalogRuleViolation('There is no tax group %d.', 'orillacart_unknown_tax_group', values: [$command->taxGroupId]);
        }
        if ($command->shippingClassId !== null && !$this->shippingClasses->exists($command->shippingClassId)) {
            throw new CatalogRuleViolation('There is no shipping class %d.', 'orillacart_unknown_shipping_class', values: [$command->shippingClassId]);
        }
        $this->makers->check($command->makerId, $command->responsibleId);
        if ($command->originCountry !== null && $this->geography->locate($command->originCountry, null) === null) {
            throw new CatalogRuleViolation('There is no country "%s".', 'orillacart_invalid_origin_country', values: [$command->originCountry]);
        }
        $sets = array_map(
            fn(int $setId): AttributeSet => $this->sets->find($setId)
                ?? throw new CatalogRuleViolation('There is no attribute set %d.', 'orillacart_unknown_attribute_set', values: [$setId]),
            array_values(array_unique($command->setIds)),
        );

        $details = new ProductDetails(
            ProductType::from($command->type),
            CatalogDrafts::pricing($command->price, $command->sale),
            $command->sku,
            $command->taxable,
            $command->taxGroupId,
            StockMode::from($command->stockMode),
            $command->purchasable,
            $command->featured,
            $command->weight,
            $command->length,
            $command->width,
            $command->height,
            $command->downloadLimit,
            $command->downloadExpiryDays,
            PriceVisibility::from($command->priceVisibility),
            $command->shippingClassId,
            Backorders::from($command->backorders),
            $command->backorderLimit,
            $command->lowStockThreshold,
            $command->taxCode === null || trim($command->taxCode) === '' ? null : trim($command->taxCode),
            $command->makerId,
            $command->responsibleId,
            $command->safetyExemption === null ? null : SafetyExemption::from($command->safetyExemption),
            $command->customsCode,
            $command->originCountry,
            $command->customsDescription === null ? null : trim($command->customsDescription),
            $command->noBarcode,
        );
        $texts = $this->texts->check($command->attributes);
        $product = $this->products->find($id);
        // A bundle holds it as it is: one that is a bundle itself, or asks the customer to choose, cannot be sold
        // in it. Refused before anything changes.
        if ($command->bundle !== null) {
            $this->refuseIfBundled($id, '%1$s is in the bundles %2$s: a bundle cannot hold a bundle. Take it out of them first.');
        }
        $required = array_any($command->attributes, static fn(SaveAttribute $attribute): bool => $attribute->required)
            || array_any($sets, static fn(AttributeSet $set): bool => $set->isActive() && array_any($set->ownAttributes(), static fn(Attribute $attribute): bool => $attribute->isRequired()));
        if ($required && !($product?->hasVariations() ?? false) && !($product !== null && self::asksToChoose($product))) {
            $this->refuseIfBundled($id, '%1$s is in the bundles %2$s, which cannot ask the customer to choose: take it out of them before making an attribute required.');
        }
        if ($product === null) {
            $product = new Product($id, $details);
        } else {
            $product->change($details);
        }
        $drafts = CatalogDrafts::attributes($command->attributes);
        $removedOptions = $product->optionIdsRemovedBy($drafts);
        [$attributesBefore, $optionsBefore] = AttributeTexts::ids($product->ownAttributes());
        $product->replaceAttributes($drafts, $sets);
        $product->makeBundle($command->bundle === null ? null : $this->bundle($command->bundle));
        $product->touch($this->clock->now());
        // The details and their names' translations together, or neither (in save()'s transaction).
        $this->products->save($product);
        $this->texts->write($texts, $product->ownAttributes(), $attributesBefore, $optionsBefore);

        return [$product, $removedOptions];
    }

    /**
     * The regular price the product list's quick edit changes; null when the product's own price is not what it
     * sells for: its variations have theirs, and a bundle priced by its items adds theirs up.
     */
    public function ownPrice(int $id): ?string
    {
        $id = $this->translations->original($id);
        $product = $this->products->find($id);

        return $product === null || !self::pricedByItself($product) ? null : (string) $product->details()->pricing->price();
    }

    /**
     * Changes the regular price only, keeping a sale, as the product list's quick edit does.
     *
     * @throws ProductNotFound      also when the product's commerce details were never saved
     * @throws CatalogRuleViolation for a negative price, or a product whose own price it does not sell for
     */
    public function changePrice(int $id, string $price): void
    {
        $id = $this->translations->original($id);
        // Read and saved in one transaction (PLAN 1149): a product saved meanwhile is read again, never written over.
        $this->transactions->run(function () use ($id, $price): void {
            $product = $this->get($id);
            if (!self::pricedByItself($product)) {
                throw new CatalogRuleViolation('Its variations, or the items of the bundle, have the prices: change them in the product\'s editor.', 'orillacart_price_not_its_own');
            }
            $details = $product->details();
            $product->change($details->withPrice(new Pricing(Money::of($price), $details->pricing->sale())));
            $product->touch($this->clock->now());
            $this->products->save($product);
        });
        $this->events->dispatch(new ProductChanged($id));
    }

    /**
     * Whether the product may be deleted for good, asked before its post goes. In a transaction, though WordPress
     * deletes the post after it: whoever answers is held to what holds inside a change (nothing leaves the shop).
     *
     * @throws \OrillaCart\Shared\Domain\RuleViolation when it must stay (ProductDeleting)
     */
    public function mayDelete(int $id): void
    {
        $this->transactions->run(function () use ($id): void {
            if ($this->products->find($id) !== null) {
                $this->events->dispatch(new ProductDeleting($id));
            }
        });
    }

    /**
     * Forgets the product's commerce details, attributes and variations; its post is being deleted.
     */
    public function delete(int $id): void
    {
        $product = $this->products->find($id);
        if ($product === null) {
            return;
        }
        $removed = new CatalogItemsRemoved(
            [$id],
            array_map(static fn(Variation $variation): int => $variation->id(), $product->variations()),
            $product->ownOptionIds(),
        );
        $files = $product->downloads();
        $variationIds = array_map(static fn(Variation $variation): int => $variation->id(), $product->variations());
        [$attributeIds, $optionIds] = AttributeTexts::ids($product->ownAttributes());
        // The details, their names' translations and what other areas kept of the items (their stock, past prices,
        // requests to hear when back) together, or none of it (PLAN 1159); the variations' posts are WordPress's.
        $this->transactions->run(function () use ($product, $attributeIds, $optionIds, $removed): void {
            $this->products->remove($product);
            $this->texts->forget($attributeIds, $optionIds);
            $this->events->dispatch($removed);
        });
        $this->packages->removed(ProductAttributePackages::KIND, $id);
        foreach ($variationIds as $variationId) {
            $this->content->deleteVariation($variationId);
        }
        foreach ($files as $file) {
            $this->events->dispatch(new DownloadRemoved($file->storageKey()));
        }
    }

    /**
     * @throws ProductNotFound      also when the product's commerce details were never saved
     * @throws CatalogRuleViolation
     */
    public function addVariation(int $productId, SaveVariation $command): VariationView
    {
        $productId = $this->translations->original($productId);
        // The variation's post and the product saved with it in one transaction, read in it (PLAN 1149).
        $variation = $this->transactions->run(function () use ($productId, $command): Variation {
            $product = $this->get($productId);
            // Any product or variation may already have the SKU, the product itself too: the variation is another item.
            $this->refuseTakenSku($command->sku, null, null);
            if (!$product->hasVariations()) {
                $this->refuseIfBundled($productId, '%1$s is in the bundles %2$s, which hold it without variations: take it out of them before adding variations.');
            }
            $details = $this->variationDetails($command);
            $names = $this->optionNames($product, $details->optionIds);

            // The post first: the variation takes its id. Should the variation be refused, the post goes again.
            $id = $this->content->createVariation($productId, trim($this->content->name($productId) . ' – ' . $names, ' –'));
            try {
                $variation = $product->addVariation($id, $details);
                $this->products->save($product);
            } catch (\Throwable $e) {
                $this->content->deleteVariation($id);

                throw $e;
            }

            return $variation;
        });
        $this->events->dispatch(new ProductChanged($productId));

        return VariationView::fromVariation($variation);
    }

    /**
     * A copy of the product to start another from: a draft, "(copy)" after its name, with its texts, terms and
     * pictures, its prices, attributes and variations (their texts and pictures too), but no SKUs (they are each one item's), no stock and no
     * downloads (their files are the product's own).
     *
     * @throws ProductNotFound
     */
    public function duplicate(int $id): ProductView
    {
        // A translation's row copies the product: its translations are texts of the original (design 51).
        $id = $this->translations->original($id);

        // The copy's post, its details and its variations together, or none of them (PLAN 1140): a refusal halfway
        // leaves no half copy behind.
        return $this->transactions->run(fn(): ProductView => $this->copied($id));
    }

    private function copied(int $id): ProductView
    {
        $original = $this->product($id);
        $copy = $this->content->copy($id);
        $attributes = array_map(static fn(AttributeView $attribute): SaveAttribute => SaveAttribute::of($attribute, asNew: true), $original->attributes);
        if (!$original->saved) {
            return $this->product($copy);
        }
        $saved = $this->save($copy, SaveProduct::unchanged($original, ['sku' => null, 'attributes' => $attributes]));
        // The copy's options are new: each takes the place of the original's at the same place.
        $options = [];
        foreach ($original->attributes as $a => $attribute) {
            foreach ($attribute->options as $o => $option) {
                $copied = $saved->attributes[$a]->options[$o] ?? null;
                $options[$option->id] = $copied?->id;
            }
        }
        foreach ($original->variations as $variation) {
            $optionIds = array_map(static fn(int $option): int => $options[$option] ?? $option, $variation->optionIds);
            $added = $this->addVariation($copy, SaveVariation::unchanged($variation, ['optionIds' => $optionIds, 'sku' => null, 'barcode' => null, 'partNumber' => null]));
            $this->content->copyVariation($variation->id, $added->id);
        }

        return $this->product($copy);
    }

    /**
     * @throws ProductNotFound
     * @throws VariationNotFound
     * @throws CatalogRuleViolation
     */
    public function changeVariation(int $productId, int $variationId, SaveVariation $command): VariationView
    {
        $productId = $this->translations->original($productId);
        $variation = $this->transactions->run(function () use ($productId, $variationId, $command): Variation {
            $product = $this->get($productId);
            $this->refuseTakenSku($command->sku, null, $variationId);
            $variation = $product->changeVariation($variationId, $this->variationDetails($command));
            $this->products->save($product);

            return $variation;
        });
        $this->events->dispatch(new ProductChanged($productId));

        return VariationView::fromVariation($variation);
    }

    /**
     * @throws ProductNotFound
     * @throws VariationNotFound
     */
    public function removeVariation(int $productId, int $variationId): void
    {
        $productId = $this->translations->original($productId);
        // The details and the variation's post together, or neither (PLAN 1149); the news once both are kept.
        $this->transactions->run(function () use ($productId, $variationId): void {
            $product = $this->get($productId);
            $holding = array_values(array_filter(
                $this->bundles($productId),
                static fn(Product $bundle): bool => array_any($bundle->bundle()->items ?? [], static fn(BundleItem $item): bool => $item->productId === $productId && \in_array($variationId, $item->variationIds, true)),
            ));
            if ($holding !== []) {
                throw new CatalogRuleViolation('The bundles %1$s hold this variation of %2$s: take it out of them first.', 'orillacart_bundled_item', values: [$this->names($holding), $this->content->name($productId)]);
            }
            $product->removeVariation($variationId);
            $this->products->save($product);
            $this->content->deleteVariation($variationId);
            // What other areas kept of the variation (its stock, past prices) goes with it (PLAN 1159).
            $this->events->dispatch(new CatalogItemsRemoved(variationIds: [$variationId]));
        });
        $this->events->dispatch(new ProductChanged($productId));
    }

    /**
     * Forgets a variation whose post is being deleted, unless the shop removed it already.
     */
    public function forgetVariation(int $variationId): void
    {
        $product = $this->products->findByVariation($variationId);
        if ($product !== null) {
            $this->removeVariation($product->id(), $variationId);
        }
    }

    /**
     * The names of the chosen options, as a variation's label shows them: "M / Blue".
     *
     * @param list<int> $optionIds
     */
    private function optionNames(Product $product, array $optionIds): string
    {
        $names = [];
        foreach ($product->offeredOptions() as [, $options]) {
            foreach ($options as $option) {
                if (\in_array($option->id(), $optionIds, true)) {
                    $names[] = $option->name();
                }
            }
        }

        return implode(' / ', $names);
    }

    private function get(int $id): Product
    {
        return $this->products->find($id) ?? throw new ProductNotFound($id);
    }

    private function name(int $id): string
    {
        if (!$this->content->exists($id)) {
            throw new ProductNotFound($id);
        }

        return $this->content->name($id);
    }

    private function refuseTakenSku(?string $sku, ?int $exceptProductId, ?int $exceptVariationId): void
    {
        if ($sku !== null && $this->products->isSkuTaken($sku, $exceptProductId, $exceptVariationId)) {
            throw new CatalogRuleViolation('Another product or variation has the SKU "%s".', 'orillacart_duplicate_sku', values: [$sku]);
        }
    }

    private function variationDetails(SaveVariation $command): VariationDetails
    {
        return new VariationDetails(
            array_values(array_unique($command->optionIds)),
            CatalogDrafts::pricing($command->price, $command->sale),
            $command->sku,
            StockMode::from($command->stockMode),
            $command->weight,
            $command->length,
            $command->width,
            $command->height,
            $command->backorders === null ? null : Backorders::from($command->backorders),
            $command->backorderLimit,
            $command->lowStockThreshold,
            $command->barcode === '' ? null : $command->barcode,
            $command->partNumber,
        );
    }

    /**
     * Checks that every item of a bundle can be sold inside it: a product with commerce details and nothing to
     * choose, or variations of a product with variations; never a bundle.
     *
     * @throws CatalogRuleViolation
     */
    private function bundle(SaveBundle $command): Bundle
    {
        $items = [];
        foreach ($command->items as $item) {
            $product = $this->products->find($item->productId)
                ?? throw new CatalogRuleViolation('Product %d has no commerce details to sell in a bundle.', 'orillacart_invalid_bundle', values: [$item->productId]);
            $name = $this->content->name($item->productId);
            if ($product->isBundle()) {
                throw new CatalogRuleViolation('%s is a bundle itself; add its items instead.', 'orillacart_invalid_bundle', values: [$name]);
            }
            if ($product->hasVariations()) {
                $offered = array_map(static fn(Variation $variation): int => $variation->id(), $product->variations());
                if ($item->variationIds === []) {
                    throw new CatalogRuleViolation('Choose which variations of %s the bundle offers.', 'orillacart_invalid_bundle', values: [$name]);
                }
                if (array_diff($item->variationIds, $offered) !== []) {
                    throw new CatalogRuleViolation('%s has no such variation.', 'orillacart_invalid_bundle', values: [$name]);
                }
            } elseif ($item->variationIds !== []) {
                throw new CatalogRuleViolation('%s has no variations.', 'orillacart_invalid_bundle', values: [$name]);
            } else {
                foreach ($product->offeredOptions() as [$attribute]) {
                    if ($attribute->isRequired()) {
                        throw new CatalogRuleViolation('%1$s asks the customer to choose %2$s, which a bundle cannot.', 'orillacart_invalid_bundle', values: [$name, strtolower($attribute->name())]);
                    }
                }
            }
            $items[] = new BundleItem($item->productId, array_values(array_unique($item->variationIds)), $item->quantity, $item->optional);
        }

        return new Bundle($items, $command->pricing, $command->discount === null || $command->discount === '' ? null : Money::of($command->discount));
    }

    /**
     * Refuses to change a product that bundles hold so that they could no longer sell it: checkout would fail.
     *
     * @param string $message with the product's name and the bundles'
     *
     * @throws CatalogRuleViolation
     */
    private function refuseIfBundled(int $productId, string $message): void
    {
        $bundles = $this->bundles($productId);
        if ($bundles !== []) {
            throw new CatalogRuleViolation($message, 'orillacart_bundled_item', values: [$this->content->name($productId), $this->names($bundles)]);
        }
    }

    /** @return list<Product> the bundles holding the product, the product itself left out */
    private function bundles(int $productId): array
    {
        $ids = array_values(array_diff($this->products->bundlesHolding([$productId]), [$productId]));

        return $ids === [] ? [] : $this->products->findMany($ids);
    }

    /** @param list<Product> $products */
    private function names(array $products): string
    {
        return implode(', ', array_map(fn(Product $product): string => '"' . $this->content->name($product->id()) . '"', $products));
    }

    /** Whether the customer must choose an option of it: a product without variations with a required attribute. */
    private static function asksToChoose(Product $product): bool
    {
        return !$product->hasVariations() && array_any($product->offeredOptions(), static fn(array $offered): bool => $offered[0]->isRequired());
    }

    /**
     * A bundle item's product name, or one of its variations' options.
     */
    private function itemName(int $productId, ?int $variationId): string
    {
        if ($variationId === null) {
            return $this->content->name($productId);
        }
        foreach ($this->products->find($productId)?->variations() ?? [] as $variation) {
            if ($variation->id() === $variationId) {
                return implode(' / ', array_map(static fn(AttributeOption $option): string => $option->name(), $variation->options()));
            }
        }

        return '#' . $variationId;
    }

    /**
     * The shop measures in other units now: every product's and variation's weight and sides converted, so
     * nothing weighs differently than it did.
     */
    public function convertMeasures(float $weightFactor, float $lengthFactor): void
    {
        // All of them in one transaction, the change of the unit's when it is changed with it (PLAN 1136): a few
        // statements over the tables, which hold on a catalog of tens of thousands where a save each would not.
        $this->transactions->run(fn() => $this->products->convertMeasures($weightFactor, $lengthFactor, $this->clock->now()));
    }

    private static function pricedByItself(Product $product): bool
    {
        return !$product->hasVariations() && $product->bundle()?->pricing !== Bundle::SUM;
    }
}

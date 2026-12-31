<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\SafetyFacts;
use OrillaCart\Catalog\Application\Dto\SafetyLack;
use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Catalog\Domain\MakerRepository;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductType;

/**
 * Who made a product and who answers for it in the EU (design 96). The one owner of that answer: the maker the product
 * names, else its brand's, else its nearest category's, else the one that makes the rest. Where two brands or two
 * categories name different makers the shop does not guess. And the one owner of what a product lacks.
 */
final readonly class ProductSafety
{
    public function __construct(
        private ProductRepository $products,
        private MakerRepository $makers,
        private ProductContent $content,
        private Makers $companies,
        private SafetyPosts $posts,
        private ProductTranslations $translations,
    ) {}

    /** @throws ProductNotFound */
    public function ofProduct(int $productId): SafetyFacts
    {
        return $this->content->exists($productId) ? $this->of($productId) : throw new ProductNotFound($productId);
    }

    public function of(int $productId): SafetyFacts
    {
        $id = $this->translations->original($productId);
        $details = $this->products->find($id)?->details();
        [$maker, $from, $divided] = $this->maker($id, $details?->makerId);
        $responsible = $this->companies->responsible($maker, $details?->responsibleId);
        $exemption = $details?->safetyExemption;
        $lacks = [];
        // One whose details were never saved is what the editor starts with: sent to customers.
        if (($details->type ?? ProductType::Physical) === ProductType::Physical && $exemption === null) {
            $isBundle = $this->products->find($id)?->bundle() !== null;
            $lacks = $this->lacks($maker, $divided, $responsible, $isBundle, $this->posts->withoutPicture([$id]) !== [], $this->posts->untranslated([$id]) !== []);
        }

        return new SafetyFacts($maker, $responsible, $from, $exemption, $lacks);
    }

    /**
     * The products sent to customers that lack something, as of() says of each, without asking it of each: the makers
     * are few and the products many.
     *
     * @return list<int> by id
     */
    public function lacking(bool $publishedOnly = false): array
    {
        $rows = $this->products->underSafetyRules();
        if ($publishedOnly) {
            $published = array_flip($this->posts->published(array_column($rows, 'id')));
            $rows = array_values(array_filter($rows, static fn(array $row): bool => isset($published[$row['id']])));
        }
        $ids = array_column($rows, 'id');
        $noPicture = array_flip($this->posts->withoutPicture($ids));
        $untranslated = array_flip($this->posts->untranslated($ids));
        $byId = [];
        $rest = null;
        $named = [];
        foreach ($this->makers->all() as $maker) {
            $byId[$maker->id()] = $maker;
            $rest = $maker->makesTheRest() ? $maker : $rest;
            foreach ($maker->brandIds() === [] && $maker->categoryIds() === [] ? [] : $this->content->productIdsInTerms($maker->categoryIds(), $maker->brandIds()) as $id) {
                $named[$id][] = $maker;
            }
        }
        $lacking = [];
        foreach ($rows as $row) {
            $id = $row['id'];
            $candidates = $named[$id] ?? [];
            [$maker, $divided] = match (true) {
                $row['maker'] !== null => [$byId[$row['maker']] ?? null, false],
                $candidates === [] => [$rest, false],
                \count($candidates) === 1 => [$candidates[0], false],
                // Its brand and its category name makers, or two of either do: which wins is maker()'s to say.
                default => (function () use ($id): array {
                    [$maker, , $divided] = $this->maker($id, null);

                    return [$maker, $divided];
                })(),
            };
            if ($this->lacks($maker, $divided, $this->companies->responsible($maker, $row['responsible']), $row['bundle'], isset($noPicture[$id]), isset($untranslated[$id])) !== []) {
                $lacking[] = $id;
            }
        }

        return $lacking;
    }

    /**
     * @return list<SafetyLack>
     */
    private function lacks(?Maker $maker, bool $divided, ?Maker $responsible, bool $isBundle, bool $noPicture, bool $untranslated): array
    {
        return array_values(array_filter([
            // A bundle of others' products shows theirs, and each of them is checked itself.
            $maker !== null || ($isBundle && !$divided) ? null : ($divided ? SafetyLack::OneMaker : SafetyLack::Maker),
            $maker !== null && $responsible === null && !$this->companies->inEu($maker) ? SafetyLack::Responsible : null,
            $noPicture ? SafetyLack::Picture : null,
            $untranslated ? SafetyLack::Translation : null,
        ], static fn(?SafetyLack $lack): bool => $lack !== null));
    }

    /**
     * @return array{?Maker, ?string, bool} its maker, where that was said, and whether two were named where one is due
     */
    private function maker(int $productId, ?int $own): array
    {
        $makers = $this->makers->all();
        if ($own !== null) {
            return [array_find($makers, static fn(Maker $maker): bool => $maker->id() === $own), SafetyFacts::PRODUCT, false];
        }
        if (array_any($makers, static fn(Maker $maker): bool => $maker->brandIds() !== [])) {
            $brands = $this->content->termIds($productId)['brands'];
            $found = array_values(array_filter($makers, static fn(Maker $maker): bool => array_intersect($maker->brandIds(), $brands) !== []));
            if ($found !== []) {
                return \count($found) === 1 ? [$found[0], SafetyFacts::BRAND, false] : [null, null, true];
            }
        }
        if (array_any($makers, static fn(Maker $maker): bool => $maker->categoryIds() !== [])) {
            $found = $this->ofCategories($productId, $makers);
            if ($found !== []) {
                return \count($found) === 1 ? [array_first($found), SafetyFacts::CATEGORY, false] : [null, null, true];
            }
        }
        $rest = array_find($makers, static fn(Maker $maker): bool => $maker->makesTheRest());

        return [$rest, $rest === null ? null : SafetyFacts::SHOP, false];
    }

    /**
     * The makers its categories name, each category's from the nearest above it that names one.
     *
     * @param list<Maker> $makers
     *
     * @return array<int, Maker> by id
     */
    private function ofCategories(int $productId, array $makers): array
    {
        $found = [];
        foreach ($this->content->categoryLines($productId) as $line) {
            foreach ($line as $category) {
                $maker = array_find($makers, static fn(Maker $one): bool => array_intersect($one->categoryIds(), $category) !== []);
                if ($maker !== null) {
                    $found[$maker->id()] = $maker;
                    break;
                }
            }
        }

        return $found;
    }
}

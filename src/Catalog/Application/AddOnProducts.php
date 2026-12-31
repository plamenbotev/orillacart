<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\OfferedVariation;
use OrillaCart\Catalog\Domain\MarkedProduct;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Extension\Catalog\CustomsSummary;
use OrillaCart\Extension\Catalog\Products;
use OrillaCart\Extension\Catalog\ProductsFound;
use OrillaCart\Extension\Catalog\ProductSummary;
use OrillaCart\Extension\Catalog\ProductVariationSummary;
use OrillaCart\Extension\Catalog\SafetySummary;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * The shop's products as the extension API gives them to add-ons: marked for their filters, read as shoppers
 * see them (design 61), and found by SKU, name or category (design 69).
 */
final readonly class AddOnProducts implements Products
{
    public function __construct(
        private ProductRepository $products,
        private ProductTranslations $translations,
        private ShopCatalog $catalog,
        private ProductContent $content,
        private ProductService $details,
        private Transactions $transactions,
        private ProductSafety $safety,
        private SafetyPosts $safetyPosts,
    ) {}

    /** At most this many found, whatever is asked. */
    public const int MOST_FOUND = 100;
    /** With a category or a SKU beside the words, the newest so many products named so are the ones narrowed. */
    private const int MOST_NARROWED = 500;
    /** Posts asked for at most, to find the products of a page: every language's posts of what a search reaches. */
    private const int MOST_POSTS_READ = 200_000;

    public function find(int $productId): ?ProductSummary
    {
        try {
            $offer = $this->catalog->offer($productId);
        } catch (ProductNotFound) {
            return null;
        }
        $terms = $this->content->termIds($offer->id);
        $details = $this->details->product($offer->id);
        $known = $this->content->identifiers([$offer->id])[$offer->id] ?? ['barcode' => '', 'partNumber' => ''];
        $partNumbers = array_column($details->variations, 'partNumber', 'id');

        return new ProductSummary(
            $offer->id,
            $offer->name,
            $offer->type,
            $offer->sku,
            $offer->price,
            $offer->regularPrice,
            $offer->forSale,
            $offer->available,
            $offer->onBackorder,
            array_map(static fn(OfferedVariation $variation): ProductVariationSummary => new ProductVariationSummary($variation->id, $variation->label, $variation->sku, $variation->price, $variation->regularPrice, $variation->forSale, $variation->available, $variation->barcode, $partNumbers[$variation->id] ?? null), $offer->variations),
            $this->content->isPublished($offer->id),
            array_map(AddOnAttributeSets::attribute(...), $details->offered),
            $terms['categories'],
            $terms['brands'],
            $this->safetyOf($offer->id),
            $known['barcode'] === '' ? null : $known['barcode'],
            $known['partNumber'] === '' ? null : $known['partNumber'],
            new CustomsSummary($details->customsCode, $details->originCountry, $details->customsDescription, $details->noBarcode),
        );
    }

    private function safetyOf(int $id): SafetySummary
    {
        $facts = $this->safety->of($id);
        $words = $this->safetyPosts->words($id);

        return new SafetySummary($facts->maker?->id(), $facts->responsible?->id(), $facts->exemption?->value, $words->warnings, array_column($words->files, 'url'));
    }

    public function search(?string $sku = null, ?string $words = null, ?int $categoryId = null, int $limit = 20, int $page = 1): array
    {
        return $this->found($sku, $words, $categoryId, $limit, $page)->products;
    }

    public function found(?string $sku = null, ?string $words = null, ?int $categoryId = null, int $limit = 20, int $page = 1): ProductsFound
    {
        $limit = max(1, min(self::MOST_FOUND, $limit));
        $skipped = (max(1, $page) - 1) * $limit;
        // One past the page, to know whether a page follows.
        $wanted = $skipped + $limit + 1;
        // Each criterion given narrows the others; words keep the newest first, ids otherwise.
        $narrowed = [];
        if ($sku !== null && $sku !== '') {
            $found = $this->products->withSku($sku);
            $narrowed[] = $found === null ? [] : [$found[0]];
        }
        if ($categoryId !== null) {
            $narrowed[] = $this->translations->originals($this->content->productIdsInTerms([$categoryId], []));
        }
        if (($words ?? '') !== '' || $narrowed === []) {
            $ids = $this->named($words ?? '', $narrowed === [] ? $wanted : max(self::MOST_NARROWED, $wanted));
        } else {
            $ids = array_shift($narrowed);
            rsort($ids);
        }
        foreach ($narrowed as $other) {
            $ids = array_intersect($ids, $other);
        }
        $ids = array_values(array_unique($ids));
        $found = [];
        // A page is counted in what was found, read or not: a product gone meanwhile, or a post never saved as a
        // product, makes its page shorter, and the pages after it are still there.
        foreach (\array_slice($ids, $skipped, $limit) as $id) {
            $product = $this->find($id);
            if ($product !== null) {
                $found[] = $product;
            }
        }

        return new ProductsFound($found, \count($ids) > $skipped + $limit);
    }

    /**
     * The products named so, newest first, each once however many languages it is written in: at least $wanted of
     * them when there are that many. A shop in three languages has three posts a product, so the posts are asked
     * for until they hold enough products or there are no more; every page reads the same list from its start.
     *
     * @return list<int>
     */
    private function named(string $words, int $wanted): array
    {
        $asked = $wanted * 2;
        while (true) {
            $posts = $this->content->idsNamed($words, $asked);
            $ids = array_values(array_unique($this->translations->originals($posts)));
            if (\count($ids) >= $wanted || \count($posts) < $asked || $asked >= self::MOST_POSTS_READ) {
                return $ids;
            }
            $asked *= 2;
        }
    }

    public function mark(int $productId, string $filterId): bool
    {
        $productId = $this->translations->original($productId);
        if (preg_match(MarkedProduct::MARK, $filterId) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a product filter\'s id: lowercase letters, digits and underscores, up to 40.', $filterId));
        }

        return $this->transactions->run(fn(): bool => $this->products->mark($productId, $filterId));
    }

    public function unmark(int $productId, string $filterId): void
    {
        $productId = $this->translations->original($productId);
        $this->transactions->run(fn() => $this->products->unmark($productId, $filterId));
    }

    public function isMarked(int $productId, string $filterId): bool
    {
        $productId = $this->translations->original($productId);
        return $this->products->isMarked($productId, $filterId);
    }
}

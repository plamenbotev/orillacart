<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductTagTaxonomy;
use OrillaCart\Storefront\Domain\ShopPagesRepository;

/**
 * The Products block that the filters, sort, count, pages and the like follow: the one they are in, while it draws
 * them; for those placed apart from it, the first one in the page's own blocks, also inside columns and groups, else in the block
 * theme's template; on a category's, tag's or brand's page, the shop page's (which ProductArchives lays out
 * there). Blocks render in order, so one above the grid cannot wait for it to say what it lists.
 */
final class ProductsOnPage
{
    public const string PRODUCTS = 'orillacart/products';
    /** The blocks that count the filters' values: a search for the page counts them for all of them. */
    private const array COUNTING = ['orillacart/product-filters', 'orillacart/active-filters'];
    private const string CACHE_GROUP = 'orillacart_request';

    private ?ShownListing $listing = null;

    public function __construct(
        private readonly ShopPagesRepository $pages,
        private readonly ShopLinks $links,
    ) {}

    /**
     * @param \Closure(): string $draw draws the blocks inside a Products block, which read the listing with listing()
     */
    public function during(ShownListing $listing, \Closure $draw): string
    {
        $before = $this->listing;
        $this->listing = $listing;
        try {
            return $draw();
        } finally {
            $this->listing = $before;
        }
    }

    /** The listing of the Products block being drawn; null outside one. */
    public function listing(): ?ShownListing
    {
        return $this->listing;
    }

    /**
     * What the Products block a block follows lists; null when the page has none. In the editor, which may not have
     * saved the page yet, the whole shop.
     *
     * @param array<string, mixed> $attributes the block's
     */
    public function scopeFor(array $attributes): ?ListingScope
    {
        return $this->scope() ?? (($attributes['preview'] ?? false) === true ? new ListingScope() : null);
    }

    /** What the page's Products block lists; null when the page has none. */
    public function scope(): ?ListingScope
    {
        if ($this->listing !== null) {
            return $this->listing->scope;
        }
        foreach ($this->sources() as $content) {
            $found = self::find($content);
            if ($found !== null) {
                return ListingScope::of($found['attributes'], $found['facets']);
            }
        }

        // A category's page without the shop page's blocks shows the Products block on its own (ProductArchives).
        return is_tax([ProductCategoryTaxonomy::NAME, ProductTagTaxonomy::NAME, ProductBrandTaxonomy::NAME]) ? ListingScope::of([], true) : null;
    }

    /**
     * Whether a Products block with these blocks inside counts the filters' values; one with none has its default
     * layout, which does.
     *
     * @param array<mixed> $inside
     */
    public static function counts(array $inside): bool
    {
        return $inside === [] || self::holdsCounting($inside);
    }

    /**
     * @param array<mixed> $blocks
     */
    private static function holdsCounting(array $blocks): bool
    {
        return array_any($blocks, static fn(mixed $block): bool => \is_array($block)
            && (\in_array($block['blockName'] ?? null, self::COUNTING, true) || (\is_array($block['innerBlocks'] ?? null) && self::holdsCounting($block['innerBlocks']))));
    }

    /**
     * Where the page's blocks are, in the order they are looked for.
     *
     * @return iterable<string>
     */
    private function sources(): iterable
    {
        $page = is_singular() ? get_queried_object() : null;
        if ($page instanceof \WP_Post) {
            yield $page->post_content;
        }
        global $_wp_current_template_content;
        if (\is_string($_wp_current_template_content)) {
            yield $_wp_current_template_content;
        }
        if (is_tax([ProductCategoryTaxonomy::NAME, ProductTagTaxonomy::NAME, ProductBrandTaxonomy::NAME])) {
            $id = $this->pages->load()->shop;
            $shop = $id === null ? null : get_post($this->links->pageInLanguage($id));
            if ($shop instanceof \WP_Post && $shop->post_status === 'publish') {
                yield $shop->post_content;
            }

            return;
        }
        // The editor's preview renders the block for the post being edited.
        $post = get_post();
        if ($post instanceof \WP_Post && $post !== $page) {
            yield $post->post_content;
        }
    }

    /**
     * The first Products block's attributes in the blocks, and whether a block among them counts the filters.
     *
     * @return array{attributes: array<mixed>, facets: bool}|null
     */
    private static function find(string $content): ?array
    {
        if (!has_block(self::PRODUCTS, $content)) {
            return null;
        }
        // The page's blocks are read once a request, however many blocks ask.
        wp_cache_add_non_persistent_groups([self::CACHE_GROUP]);
        $key = 'products_on_page:' . md5($content);
        $known = wp_cache_get($key, self::CACHE_GROUP);
        if (\is_array($known) && \is_array($known['attributes'] ?? null) && \is_bool($known['facets'] ?? null)) {
            return ['attributes' => $known['attributes'], 'facets' => $known['facets']];
        }
        $blocks = parse_blocks($content);
        $products = self::products($blocks);
        if ($products === null) {
            return null;
        }
        $facets = self::holdsCounting($blocks) || self::counts(\is_array($products['innerBlocks'] ?? null) ? $products['innerBlocks'] : []);
        $found = ['attributes' => \is_array($products['attrs'] ?? null) ? $products['attrs'] : [], 'facets' => $facets];
        wp_cache_set($key, $found, self::CACHE_GROUP);

        return $found;
    }

    /**
     * The first Products block among them and those inside them.
     *
     * @param array<mixed> $blocks
     *
     * @return array<mixed>|null
     */
    private static function products(array $blocks): ?array
    {
        foreach ($blocks as $block) {
            if (!\is_array($block)) {
                continue;
            }
            $found = ($block['blockName'] ?? null) === self::PRODUCTS ? $block : self::products(\is_array($block['innerBlocks'] ?? null) ? $block['innerBlocks'] : []);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}

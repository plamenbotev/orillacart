<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Catalog\CatalogPage;
use OrillaCart\Extension\Catalog\CatalogProduct;
use OrillaCart\Extension\Catalog\CatalogQuery;
use OrillaCart\Extension\Catalog\CustomsSummary;
use OrillaCart\Extension\Catalog\ProductSummary;
use OrillaCart\Extension\Catalog\ProductVariationSummary;
use OrillaCart\Extension\Catalog\SafetySummary;
use OrillaCart\Extension\Storefront\ShownProduct;

/**
 * The product mockups (design 93): the made-up products a test or a preview finds in the catalogue, the same in every
 * shop. They are the ones that most often break an extension: on sale, with choices, sold out, on backorder, with a
 * hidden price, without a picture, with a very long name. Given as the shop's own classes, so a script reads them
 * through the same maps as real ones.
 *
 * A query is answered by what the mockups have: words, prices, stock, sale, featured, the order and the page. They stand in
 * every category, tag, brand and filter, which are the shop's and not known here.
 */
final readonly class ProductMockups
{
    /** The first one's id; far from the ids of a shop, so a fixture of a test's own is not taken for one. */
    public const int FIRST = 900_000_001;

    /** Its name, type, price, price without the sale, highest price, whether in stock, on backorder, with a picture, featured. */
    private const array PRODUCTS = [
        ['Desk lamp', 'physical', '49.00', null, null, true, false, true, true],
        ['Wool blanket', 'physical', '39.90', '59.90', null, true, false, true, false],
        ['Cotton T-shirt', 'physical', '15.00', null, '22.00', true, false, true, false],
        ['Ceramic mug', 'physical', '12.50', null, null, false, false, true, false],
        ['Oak side table', 'physical', '180.00', null, null, true, true, true, true],
        ['Garden house, made to order', 'physical', null, null, null, false, false, true, false],
        ['Photography course', 'virtual', '95.00', null, null, true, false, false, false],
        ['Rechargeable outdoor lantern with dimmer, warm and cold light, a folding handle, a magnetic base and a two-metre USB-C charging cable', 'physical', '1249.00', '1499.00', null, true, false, true, false],
    ];

    public function __construct(private MainFile $plugin) {}

    public function list(CatalogQuery $query): CatalogPage
    {
        $words = mb_strtolower(trim($query->words ?? ''));
        $found = array_values(array_filter($this->all(), static fn(CatalogProduct $p): bool => ($words === '' || str_contains(mb_strtolower($p->name), $words))
            && (!$query->inStock || $p->inStock)
            && (!$query->featured || $p->featured)
            && (!$query->onSale || $p->regularPrice !== null)
            && ($query->priceMin === null || (float) ($p->highestPrice ?? $p->price) >= (float) $query->priceMin)
            && ($query->priceMax === null || ($p->price !== null && (float) $p->price <= (float) $query->priceMax))));
        $by = match ($query->sort) {
            'name' => static fn(CatalogProduct $a, CatalogProduct $b): int => strcasecmp($a->name, $b->name),
            'newest' => static fn(CatalogProduct $a, CatalogProduct $b): int => $b->id <=> $a->id,
            'price_asc' => static fn(CatalogProduct $a, CatalogProduct $b): int => (float) $a->price <=> (float) $b->price,
            'price_desc' => static fn(CatalogProduct $a, CatalogProduct $b): int => (float) $b->price <=> (float) $a->price,
            default => static fn(CatalogProduct $a, CatalogProduct $b): int => $a->id <=> $b->id,
        };
        usort($found, $by);
        $perPage = max(1, min(CatalogQuery::MOST_PER_PAGE, $query->perPage));
        $page = max(1, $query->page);
        $shown = \array_slice($found, ($page - 1) * $perPage, $perPage);
        $prices = array_map(floatval(...), array_filter(array_column($found, 'price'), \is_string(...)));

        return new CatalogPage(
            $shown,
            \count($found),
            $page,
            max(1, (int) ceil(\count($found) / $perPage)),
            $perPage,
            [],
            $query->facets && $prices !== [] ? [number_format(min($prices), 2, '.', ''), number_format(max($prices), 2, '.', '')] : null,
            $query->cards ? '<ul class="orillacart-products">' . implode('', array_map(static fn(CatalogProduct $p): string => \sprintf('<li>%s</li>', htmlspecialchars($p->name)), $shown)) . '</ul>' : null,
            ['order' => 'Recommended', 'newest' => 'Newest', 'name' => 'Name', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low'],
        );
    }

    /** One of them as shop.products.find gives a product; null for an id that is none of theirs. */
    public function find(int $id): ?ProductSummary
    {
        $product = $this->all()[$id - self::FIRST] ?? null;
        if ($product === null) {
            return null;
        }
        $variations = $product->highestPrice === null ? [] : [
            new ProductVariationSummary($id * 10 + 1, 'Small', "MOCKUP-{$id}-S", (string) $product->price, null, true, 5),
            new ProductVariationSummary($id * 10 + 2, 'Large', "MOCKUP-{$id}-L", $product->highestPrice, null, false, 0),
        ];

        return new ProductSummary($id, $product->name, $product->type, "MOCKUP-{$id}", $product->price ?? '0', $product->regularPrice, $product->forSale, $product->inStock ? ($product->type === 'virtual' ? null : 5) : 0, $product->onBackorder, $variations, true, safety: new SafetySummary(null, null, null, '', []), customs: new CustomsSummary(null, null, null, false));
    }

    /** One of them as the shop hands a product page's block its product. */
    public function shown(int $id): ?ShownProduct
    {
        $listed = $this->all()[$id - self::FIRST] ?? null;
        $product = $this->find($id);

        return $listed === null || $product === null ? null : new ShownProduct($id, $product->name, $listed->url, $product->sku, $product->price, $product->regularPrice, $product->forSale, $product->available, '4.5', 12);
    }

    /** @return list<CatalogProduct> */
    private function all(): array
    {
        $all = [];
        foreach (self::PRODUCTS as $at => [$name, $type, $price, $regular, $highest, $inStock, $onBackorder, $pictured, $featured]) {
            $image = $pictured ? ['url' => $this->plugin->address('blocks/product-mockup.svg'), 'alt' => $name, 'width' => 300, 'height' => 300] : null;
            $all[] = new CatalogProduct(self::FIRST + $at, $name, $type, '/product/mockup-' . ($at + 1) . '/', $image, $price, $regular, $highest, true, $inStock && $price !== null, $inStock, $onBackorder, $featured);
        }

        return $all;
    }
}

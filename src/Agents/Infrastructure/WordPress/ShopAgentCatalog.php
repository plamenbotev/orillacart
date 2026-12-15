<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\AgentCatalog;
use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Catalog\Application\Dto\AttributeView;
use OrillaCart\Catalog\Application\Dto\OfferedVariation;
use OrillaCart\Catalog\Application\Dto\OptionView;
use OrillaCart\Catalog\Application\Dto\ProductOffer;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductGallery;
use OrillaCart\Reviews\Application\Dto\RatingView;
use OrillaCart\Search\Application\Dto\SearchQuery;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductCards;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopListing;

/**
 * The shop's products as a UCP catalogue: the shop page's search (ShopListing) and its cards (ProductCards), so
 * an agent finds what a shopper finds, published and not behind a password, priced as the shop shows a visitor,
 * or the customer whose link the agent holds. The price filter reads the prices every visitor sees.
 * A product's variants are its variations, or, for a simple product, itself; a variant's id is what checkout
 * takes (AgentCheckouts::ITEM). Amounts are in the currency's smallest unit.
 */
final readonly class ShopAgentCatalog implements AgentCatalog
{
    public function __construct(
        private ShopListing $listing,
        private ProductCards $cards,
        private Currencies $currencies,
    ) {}

    public function search(?string $query, array $categories, ?int $priceMin, ?int $priceMax, ?string $cursor, int $limit, ?int $customer = null, bool $inStock = false, array $brands = [], array $options = []): array
    {
        $page = $cursor !== null && preg_match('/^p([1-9][0-9]{0,4})$/', $cursor, $match) === 1 ? (int) $match[1] : 1;
        $words = SearchQuery::words($query ?? '');
        $currency = $this->currencies->current();
        $category = self::category($categories);
        $brandIds = self::brands($brands);
        $chosen = $this->chosen($options, $category);
        if ($brandIds === null || $chosen === null) {
            // A brand or a filter the shop has not: nothing, never everything.
            return ['products' => [], 'pagination' => ['has_next_page' => false, 'total_count' => 0]];
        }
        $choices = [
            'category' => '',
            'category_id' => $category,
            'tag' => '',
            'tag_id' => null,
            'search' => $words,
            'brands' => $brandIds,
            'options' => $chosen,
            'price_min' => $priceMin === null ? null : $this->major($priceMin, $currency),
            'price_max' => $priceMax === null ? null : $this->major($priceMax, $currency),
            'in_stock' => $inStock,
            'sort' => $words === '' ? 'order' : 'relevance',
            'page' => $page,
            'view' => '',
        ];
        $result = $this->listing->search($choices, ($page - 1) * $limit, $limit, false);
        $products = $this->products($result->ids, $currency, $customer);
        $more = $page * $limit < $result->total;

        return ['products' => $products, 'pagination' => ['has_next_page' => $more, 'total_count' => $result->total] + ($more ? ['cursor' => 'p' . ($page + 1)] : [])];
    }

    public function lookup(array $ids, ?int $customer = null): array
    {
        // What was asked for, by product: its id for the product with all it is sold as, a variant's for that one.
        $asked = [];
        foreach (\array_slice($ids, 0, 50) as $id) {
            if (preg_match(AgentCheckouts::ITEM, $id, $match) === 1) {
                $asked[(int) $match[1]][$id] = true;
            }
        }
        $products = [];
        foreach ($this->products(array_keys($asked), $this->currencies->current(), $customer) as $product) {
            $own = \is_string($product['id'] ?? null) ? $product['id'] : '';
            $wanted = $asked[(int) substr($own, 5)] ?? [];
            $variants = [];
            foreach (\is_array($product['variants'] ?? null) ? $product['variants'] : [] as $variant) {
                // UCP's correlation: which id of the request gave this variant, and how.
                $id = \is_array($variant) && \is_string($variant['id'] ?? null) ? $variant['id'] : '';
                $inputs = array_merge(
                    isset($wanted[$id]) ? [['id' => $id, 'match' => 'exact']] : [],
                    isset($wanted[$own]) && $id !== $own ? [['id' => $own, 'match' => 'featured']] : [],
                );
                if (\is_array($variant) && $inputs !== []) {
                    $variants[] = $variant + ['inputs' => $inputs];
                }
            }
            if ($variants !== []) {
                $products[] = ['variants' => $variants] + $product;
            }
        }

        return $products;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function products(array $ids, string $currency, ?int $customer): array
    {
        $products = [];
        foreach ($this->cards->cards($ids, true, $customer) as $card) {
            $offer = $card['offer'];
            if (!$offer instanceof ProductOffer || $offer->priceHidden) {
                continue;
            }
            $products[] = $this->product($offer, \is_string($card['url'] ?? null) ? $card['url'] : '', \is_string($card['excerpt'] ?? null) ? $card['excerpt'] : '', $currency, ($card['rating'] ?? null) instanceof RatingView ? $card['rating'] : null);
        }

        return $products;
    }

    /** @return array<string, mixed> */
    private function product(ProductOffer $offer, string $url, string $excerpt, string $currency, ?RatingView $rating): array
    {
        // What a variation's options are called, by option id: only for a product sold in variations, whose
        // attributes are the ones its variations use.
        $named = [];
        foreach ($offer->variations === [] ? [] : $offer->attributes as $attribute) {
            foreach ($attribute->options as $option) {
                $named[$option->id] = ['name' => $attribute->name, 'id' => (string) $option->id, 'label' => $option->name];
            }
        }
        $media = self::media($offer->id);
        $variants = $offer->variations === []
            ? [$this->variant('prod_' . $offer->id, $offer->name, $offer->price, $offer->regularPrice, $offer->forSale && !$offer->soldOut, $offer->onBackorder, $offer->sku, $url, $currency, [])]
            : array_map(fn(OfferedVariation $v): array => $this->variant('prod_' . $offer->id . '_var_' . $v->id, $v->label, $v->price, $v->regularPrice, $v->forSale && !$v->soldOut, $v->onBackorder, $v->sku, $url, $currency, array_values(array_intersect_key($named, array_flip($v->optionIds)))), $offer->variations);
        $low = $offer->price;
        $high = $offer->highestPrice ?? $offer->price;
        $product = [
            'id' => 'prod_' . $offer->id,
            'title' => $offer->name,
            'description' => ['plain' => trim(wp_strip_all_tags($excerpt))],
            'url' => $url,
            'price_range' => ['min' => $this->price($low, $currency), 'max' => $this->price($high, $currency)],
            'variants' => $variants,
        ];
        if ($offer->regularPrice !== null) {
            $product['list_price_range'] = ['min' => $this->price($offer->regularPrice, $currency), 'max' => $this->price($offer->regularPrice, $currency)];
        }
        if ($media !== []) {
            $product['media'] = $media;
        }
        $categories = get_the_terms($offer->id, ProductCategoryTaxonomy::NAME);
        if (\is_array($categories) && $categories !== []) {
            // By path, as the shop's menu shows it: "Lighting > Desk lamps".
            $product['categories'] = array_values(array_map(static fn(\WP_Term $term): array => ['value' => self::path($term), 'taxonomy' => 'merchant'], $categories));
        }
        if ($named !== []) {
            $product['options'] = array_values(array_map(
                static fn(AttributeView $attribute): array => ['name' => $attribute->name, 'values' => array_map(static fn(OptionView $option): array => ['id' => (string) $option->id, 'label' => $option->name], $attribute->options)],
                array_filter($offer->attributes, static fn(AttributeView $attribute): bool => $attribute->options !== []),
            ));
        }
        if ($rating !== null && $rating->count > 0) {
            $product['rating'] = ['value' => (float) $rating->average, 'scale_min' => 1, 'scale_max' => 5, 'count' => $rating->count];
        }

        return $product;
    }

    /**
     * @param list<array{name: string, id: string, label: string}> $options what the variation is, of each attribute
     *
     * @return array<string, mixed>
     */
    private function variant(string $id, string $title, string $price, ?string $regular, bool $available, bool $backorder, ?string $sku, string $url, string $currency, array $options): array
    {
        $status = match (true) {
            !$available => 'out_of_stock',
            $backorder => 'backorder',
            default => 'in_stock',
        };

        return ['id' => $id, 'title' => $title, 'description' => ['plain' => $title], 'price' => $this->price($price, $currency), 'availability' => ['available' => $available, 'status' => $status], 'url' => $url]
            + ($options === [] ? [] : ['options' => $options])
            + ($regular === null ? [] : ['list_price' => $this->price($regular, $currency)])
            + ($sku === null || $sku === '' ? [] : ['sku' => $sku]);
    }

    /** @return list<array<string, mixed>> */
    private static function media(int $productId): array
    {
        // The product's picture first, then its gallery's, as the product page shows them.
        $media = [];
        foreach (\array_slice(array_values(array_unique([(int) get_post_thumbnail_id($productId), ...ProductGallery::of($productId)])), 0, 12) as $picture) {
            $source = $picture > 0 ? wp_get_attachment_image_src($picture, 'large') : false;
            if ($source === false) {
                continue;
            }
            $alt = get_post_meta($picture, '_wp_attachment_image_alt', true);
            $media[] = ['type' => 'image', 'url' => $source[0], 'alt_text' => \is_string($alt) ? $alt : '', 'width' => $source[1], 'height' => $source[2]];
        }

        return $media;
    }

    /** A category with those above it: "Lighting > Desk lamps". */
    private static function path(\WP_Term $term): string
    {
        $names = [$term->name];
        foreach (get_ancestors($term->term_id, ProductCategoryTaxonomy::NAME, 'taxonomy') as $ancestor) {
            $parent = get_term($ancestor, ProductCategoryTaxonomy::NAME);
            if ($parent instanceof \WP_Term) {
                array_unshift($names, $parent->name);
            }
        }

        return implode(' > ', $names);
    }

    /**
     * The first of the categories named, by id, name or path ("Lighting > Desk lamps", as a product names it).
     *
     * @param list<string> $categories
     */
    private static function category(array $categories): ?int
    {
        foreach ($categories as $category) {
            $category = trim(substr($category, (int) strrpos(' > ' . $category, ' > ')));
            $term = ctype_digit($category) ? get_term((int) $category, ProductCategoryTaxonomy::NAME) : get_term_by('name', $category, ProductCategoryTaxonomy::NAME);
            if ($term instanceof \WP_Term) {
                return $term->term_id;
            }
        }

        return $categories === [] ? null : 0;
    }

    /**
     * The brands named, by id or name: null when some were named and the shop has none of them.
     *
     * @param list<string> $brands
     *
     * @return list<int>|null
     */
    private static function brands(array $brands): ?array
    {
        $ids = [];
        foreach ($brands as $brand) {
            $term = ctype_digit($brand) ? get_term((int) $brand, ProductBrandTaxonomy::NAME) : get_term_by('name', $brand, ProductBrandTaxonomy::NAME);
            if ($term instanceof \WP_Term) {
                $ids[] = $term->term_id;
            }
        }

        return $brands !== [] && $ids === [] ? null : \array_slice(array_values(array_unique($ids)), 0, SearchQuery::MAX_BRANDS);
    }

    /**
     * The shop's filters an agent chose, by filter key: a filter is named by its label as shoppers see it, by its
     * key, or by an attribute it covers (the name a product's options carry). Null when one is no filter of the
     * shop's for this category.
     *
     * @param array<string, list<string>> $options
     *
     * @return array<string, list<string>>|null
     */
    private function chosen(array $options, ?int $category): ?array
    {
        if ($options === []) {
            return [];
        }
        $keys = [];
        foreach ($this->listing->definitions($category) as $filter) {
            foreach ([$filter->key, $filter->label, ...array_values($filter->translations), ...$filter->attributes] as $name) {
                $keys[mb_strtolower($name)] ??= $filter->key;
            }
        }
        $chosen = [];
        foreach ($options as $name => $values) {
            $key = $keys[mb_strtolower($name)] ?? null;
            if ($key === null) {
                return null;
            }
            $chosen[$key] = array_values(array_unique([...$chosen[$key] ?? [], ...$values]));
        }

        return $chosen;
    }

    /**
     * A price of the shop's in the currency the request is priced in (the shop's own, or the one the agent said
     * the buyer prefers), as checkout will charge it.
     *
     * @return array{amount: int, currency: string}
     */
    private function price(string $amount, string $currency): array
    {
        return ['amount' => (int) str_replace('.', '', $this->currencies->price(Money::of($amount), $currency)->format($this->currencies->decimals($currency))), 'currency' => $currency];
    }

    /** An amount the agent gave in the request's currency, in the shop's own, as the listing filters by. */
    private function major(int $minor, string $currency): string
    {
        $decimals = $this->currencies->decimals($currency);
        $amount = $decimals === 0 ? (string) $minor : number_format($minor / 10 ** $decimals, $decimals, '.', '');

        return $this->currencies->back(Money::of($amount), $currency)->toFixed();
    }
}

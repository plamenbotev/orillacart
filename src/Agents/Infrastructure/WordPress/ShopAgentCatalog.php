<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\AgentCatalog;
use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\Dto\CatalogSearch;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Cart\Application\ProductChoices;
use OrillaCart\Catalog\Application\Dto\AttributeView;
use OrillaCart\Catalog\Application\Dto\OfferedVariation;
use OrillaCart\Catalog\Application\Dto\OptionView;
use OrillaCart\Catalog\Application\Dto\ProductOffer;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductGallery;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Reviews\Application\Dto\RatingView;
use OrillaCart\Search\Application\Dto\SearchQuery;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\MinorUnits;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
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
        private ProductChoices $carts,
        private Translations $translations,
    ) {}

    public function search(CatalogSearch $search, ?int $customer = null): array
    {
        $cursor = $search->cursor;
        $limit = $search->limit;
        $page = $cursor !== null && preg_match('/^p([1-9][0-9]{0,4})$/D', $cursor, $match) === 1 ? (int) $match[1] : 1;
        $words = SearchQuery::words($search->query ?? '');
        $currency = $this->currencies->current();
        $category = self::category($search->categories);
        $brandIds = self::brands($search->brands);
        $chosen = $this->chosen($search->options, $category);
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
            'price_min' => $search->priceMin === null ? null : $this->major($search->priceMin, $currency),
            'price_max' => $search->priceMax === null ? null : $this->major($search->priceMax, $currency),
            'in_stock' => $search->inStock,
            'sort' => $words === '' ? 'order' : 'relevance',
            'page' => $page,
            'view' => '',
        ];
        $result = $this->listing->search($choices, ($page - 1) * $limit, $limit, false);
        $choosy = [];
        $products = $this->products($result->ids, $currency, $customer, $choosy);
        $more = $page * $limit < $result->total;

        return ['products' => $products, 'pagination' => ['has_next_page' => $more, 'total_count' => $result->total] + ($more ? ['cursor' => 'p' . ($page + 1)] : [])] + $this->told($products, $choosy);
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
        $choosy = [];
        foreach ($this->products(array_keys($asked), $this->currencies->current(), $customer, $choosy) as $product) {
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

        return ['products' => $products] + $this->told($products, $choosy);
    }

    /**
     * What the agent is told of the products the buyer orders with choices it cannot make (PLAN 1021): one message
     * each, with where the buyer orders it. A line of such a product is refused at checkout (AgentCheckouts).
     *
     * @param list<array<string, mixed>> $products
     * @param array<string, true>        $choosy   the ids of the products that want choices
     *
     * @return array{messages?: list<array<string, string>>}
     */
    private function told(array $products, array $choosy): array
    {
        $messages = [];
        foreach ($products as $index => $product) {
            if (\is_string($product['id'] ?? null) && isset($choosy[$product['id']])) {
                $messages[] = ['type' => 'info', 'code' => 'buyer_input_required', 'path' => '$.products[' . $index . ']', 'content' => $this->translations->text(Text::of(
                    '"%1$s" is ordered with choices an agent cannot make yet (an option to choose, a bundle\'s parts, a text to give): the buyer orders it on its page, %2$s',
                    \is_string($product['title'] ?? null) ? $product['title'] : '',
                    \is_string($product['url'] ?? null) ? $product['url'] : '',
                ))];
            }
        }

        return $messages === [] ? [] : ['messages' => $messages];
    }

    /**
     * @param list<int>           $ids
     * @param array<string, true> $choosy given the ids of the products the buyer orders with choices an agent cannot make
     *
     * @return list<array<string, mixed>>
     */
    private function products(array $ids, string $currency, ?int $customer, array &$choosy): array
    {
        $products = [];
        foreach ($this->cards->cards($ids, true, $customer) as $card) {
            $offer = $card['offer'];
            if (!$offer instanceof ProductOffer || $offer->priceHidden) {
                continue;
            }
            $products[] = $this->product($offer, \is_string($card['url'] ?? null) ? $card['url'] : '', \is_string($card['excerpt'] ?? null) ? $card['excerpt'] : '', $currency, ($card['rating'] ?? null) instanceof RatingView ? $card['rating'] : null);
            // Asked as a cart asks, of the product (or its first variation) with nothing chosen.
            if ($this->carts->wantsChoices($offer->id, $offer->variations === [] ? [] : $offer->variations[0]->optionIds)) {
                $choosy[Ucp::itemId($offer->id)] = true;
            }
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
            ? [$this->variant(Ucp::itemId($offer->id), $offer->name, $offer->price, $offer->regularPrice, $offer->forSale && !$offer->soldOut, $offer->onBackorder, $offer->sku, $url, $currency, [])]
            : array_map(fn(OfferedVariation $v): array => $this->variant(Ucp::itemId($offer->id, $v->id), $v->label, $v->price, $v->regularPrice, $v->forSale && !$v->soldOut, $v->onBackorder, $v->sku, $url, $currency, array_values(array_intersect_key($named, array_flip($v->optionIds)))), $offer->variations);
        $low = $offer->price;
        $high = $offer->highestPrice ?? $offer->price;
        $product = [
            'id' => Ucp::itemId($offer->id),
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
            $product['categories'] = array_values(array_map(static fn(\WP_Term $term): array => ['value' => WordPressProductPosts::path($term), 'taxonomy' => 'merchant'], $categories));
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

    /**
     * The first of the categories named, by id, name or path ("Lighting > Desk lamps", as a product names it).
     *
     * @param list<string> $categories
     */
    private static function category(array $categories): ?int
    {
        foreach ($categories as $category) {
            // The last name of the path (TermNames): a name's own ">" is written "\>".
            $names = TermNames::names($category);
            $category = $names === [] ? '' : $names[\count($names) - 1];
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
        return ['amount' => MinorUnits::of($this->currencies->price(Money::of($amount), $currency), $currency), 'currency' => $currency];
    }

    /** An amount the agent gave in the request's currency, in the shop's own, as the listing filters by. */
    private function major(int $minor, string $currency): string
    {
        return $this->currencies->back(Money::of(MinorUnits::major($minor, $currency)), $currency)->toFixed();
    }
}

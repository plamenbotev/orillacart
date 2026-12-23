<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure\Doctrine;

use OrillaCart\Search\Application\CatalogSearch;
use OrillaCart\Search\Application\Dto\Facet;
use OrillaCart\Search\Application\Dto\FacetCount;
use OrillaCart\Search\Application\Dto\OptionFilter;
use OrillaCart\Search\Application\Dto\SearchQuery;
use OrillaCart\Search\Application\Dto\SearchResult;
use OrillaCart\Search\Application\Dto\SearchSort;
use OrillaCart\Search\Domain\Facets;
use OrillaCart\Shared\Persistence\FullTextQuery;

/**
 * Searches the database engine's tables. Product-wide conditions (words, categories, brands, featured, on sale)
 * test the document and the product's terms; options, price and stock must hold for one variant together. A facet
 * counts the products every other condition leaves, so choosing "M" still shows how many "L" would find. In a
 * language, a product's document is its words in it, else its own (unless the query leaves those out); values are
 * named in it.
 *
 * Every option value in the index belongs to a variant (PLAN 1031), so a search starts from the values chosen and
 * a facet from its own values, each found and counted in an index: what they cost follows how many products
 * match, not how many the shop has. A variant's values hold its price and stock (PLAN 1032), so a count within
 * a price range or of what is in stock reads them where it counts. The documents are read only for what they alone hold: words, the featured
 * and on sale marks, and which products a language has.
 */
final readonly class MysqlCatalogSearch implements CatalogSearch
{
    /** The facet key of the price range, which no option filter can take. */
    private const string PRICE = "\0price";
    /** So many products of SKUs that start with the words are named by id in a search; more are asked of each document. */
    private const int FEW_SKUS = 200;
    /** So many products of the variants that match are found once and named by id to the queries of a search; more are looked up by each. */
    private const int FEW_PRODUCTS = 5000;

    public function __construct(private SearchTables $tables) {}

    public function search(SearchQuery $query): SearchResult
    {
        $text = $query->text === null ? '' : trim($query->text);
        $asked = $text === '' ? null : new SearchedWords($text, FullTextQuery::parse($text), $this->productsOfSku($text));

        $params = new SqlParams();
        // Found by the search that counted these choices, or now.
        $found = $query->found !== null ? array_map(intval(...), $query->found) : $this->productsFound($query);
        $where = [...$this->documentConditions($query, $asked, $params), ...$this->termConditions($query, 'd.product_id', $params, null), ...$this->ofVariants($query, 'd.product_id', $params, $found)];
        $where = implode(' AND ', $where);
        $documents = $this->tables->documents();
        $connection = $this->tables->connection();

        $total = $query->count ? (int) self::scalar($connection->fetchOne("SELECT COUNT(*) FROM {$documents} d WHERE {$where}", $params->values())) : 0;
        $order = $this->order($query->sort, $asked?->words, $params);
        $rows = $query->limit < 1 ? [] : $connection->fetchFirstColumn(
            \sprintf('SELECT d.product_id FROM %s d WHERE %s ORDER BY %s LIMIT %d OFFSET %d', $documents, $where, $order, $query->limit, max(0, $query->offset)),
            $params->values(),
        );
        $ids = array_map(static fn(mixed $id): int => (int) self::scalar($id), $rows);

        if (!$query->facets) {
            return new SearchResult($ids, $total, found: $found);
        }

        $facets = [
            $this->termFacet(Facet::CATEGORIES, Facets::CATEGORY, $query, $asked, $found),
            $this->termFacet(Facet::BRANDS, Facets::BRAND, $query, $asked, $found),
        ];
        foreach ($query->options as $filter) {
            $facets[] = $this->optionFacet($filter, $query, $asked);
        }

        return new SearchResult($ids, $total, $facets, $this->priceRange($query, $asked), $found);
    }

    /**
     * @param list<int>|null $found the products of the variants that match, where they were few
     */
    private function termFacet(string $key, string $facet, SearchQuery $query, ?SearchedWords $asked, ?array $found): Facet
    {
        $params = new SqlParams();
        // A count of categories or brands leaves out its own choice, which is no condition on variants.
        $where = ['f.facet = ' . $params->add($facet), ...$this->termConditions($query, 'f.product_id', $params, $key), ...$this->ofVariants($query, 'f.product_id', $params, $found)];

        return new Facet($key, $this->counts($this->counted("{$this->tables->values()} f", 'f.product_id', $where, $query, $asked, $params), $params, $query->locale));
    }

    private function optionFacet(OptionFilter $filter, SearchQuery $query, ?SearchedWords $asked): Facet
    {
        $params = new SqlParams();
        $where = [
            'f.facet IN (' . $params->list(self::attributeFacets($filter)) . ')',
            ...$this->variantConditions($query, 'f', $params, $filter->key),
            ...$this->optionConditions($query, 'f.variant_id', $params, $filter->key),
            ...$this->termConditions($query, 'f.product_id', $params, $filter->key),
        ];

        return new Facet($filter->key, $this->counts($this->counted("{$this->tables->values()} f", 'f.product_id', $where, $query, $asked, $params), $params, $query->locale));
    }

    /**
     * The count of a facet's values: from its values alone where the documents hold nothing asked for; from the
     * documents first where words or a mark choose few of them; from the values first otherwise, whatever the
     * database would guess. The products of a value may spell its label differently ("M", "m"): each value comes
     * with the row of the least spelling by bytes, so the label shown does not follow the row order of whatever plan
     * the database took, and is read from that one row (PLAN 1340).
     *
     * @param list<string> $where
     */
    private function counted(string $values, string $product, array $where, SearchQuery $query, ?SearchedWords $asked, SqlParams $params): string
    {
        return 'SELECT f.value, MIN(CONCAT(BINARY f.spelling, 0x00, f.id)) AS named, COUNT(DISTINCT f.product_id) AS products FROM '
            . $this->withDocuments($values, $product, $where, $query, $asked, $params) . ' GROUP BY f.value';
    }

    /**
     * The lowest and the highest price among the variants that match, whatever prices are asked for. Where an option
     * is chosen they are read with its values (each holds its variant's price, PLAN 1032), from the fewest; asked
     * of every variant, "has it that option?" read them all (PLAN 1037).
     *
     * @return array{string, string}|null
     */
    private function priceRange(SearchQuery $query, ?SearchedWords $asked): ?array
    {
        $params = new SqlParams();
        [$from, $where] = $this->variantsMatching($query, $params, self::PRICE);
        $where = ['a.price IS NOT NULL', ...$where, ...$this->termConditions($query, 'a.product_id', $params, self::PRICE)];
        $row = $this->tables->connection()->fetchAssociative(
            'SELECT MIN(a.price) AS low, MAX(a.price) AS high FROM ' . $this->withDocuments($from, 'a.product_id', $where, $query, $asked, $params),
            $params->values(),
        );
        $low = $row['low'] ?? null;
        $high = $row['high'] ?? null;

        return \is_string($low) && \is_string($high) ? [self::decimal($low), self::decimal($high)] : null;
    }

    /**
     * The counts with their labels, by label.
     *
     * @return list<FacetCount>
     */
    private function counts(string $sql, SqlParams $params, ?string $locale): array
    {
        $counted = [];
        foreach ($this->tables->connection()->fetchAllAssociative($sql, $params->values()) as $row) {
            $named = explode("\0", (string) self::scalar($row['named'] ?? ''));
            $counted[(int) end($named)] = [(string) self::scalar($row['value'] ?? ''), $named[0], (int) self::scalar($row['products'] ?? 0)];
        }
        $counts = [];
        foreach ($this->labels(array_keys($counted), $locale) as $id => $label) {
            $counts[] = new FacetCount($counted[$id][0], $label, $counted[$id][2]);
            unset($counted[$id]);
        }
        // A row the index wrote anew between the two reads: its value goes by how the label starts.
        foreach ($counted as [$value, $spelling, $products]) {
            $counts[] = new FacetCount($value, $spelling, $products);
        }

        return $counts;
    }

    /**
     * The labels of some rows of the values, in the language where the index has one, else the value's own.
     *
     * @param list<int> $ids
     *
     * @return array<int, string> by the row's id, in the order of the labels
     */
    private function labels(array $ids, ?string $locale): array
    {
        if ($ids === []) {
            return [];
        }
        $params = new SqlParams();
        $label = $locale === null ? 'label' : \sprintf('COALESCE(JSON_UNQUOTE(JSON_EXTRACT(labels, %s)), label)', $params->add('$."' . $locale . '"'));
        $rows = $this->tables->connection()->fetchAllAssociative(
            \sprintf('SELECT id, CONVERT(BINARY %s USING utf8mb4) AS label FROM %s WHERE id IN (%s) ORDER BY label, id', $label, $this->tables->values(), implode(', ', $ids)),
            $params->values(),
        );
        $labels = [];
        foreach ($rows as $row) {
            $labels[(int) self::scalar($row['id'] ?? 0)] = (string) self::scalar($row['label'] ?? '');
        }

        return $labels;
    }

    /**
     * "FROM" a table of values or variants and its conditions, joined to the documents only where they hold
     * something asked for.
     *
     * @param list<string> $where
     */
    private function withDocuments(string $table, string $product, array $where, SearchQuery $query, ?SearchedWords $asked, SqlParams $params): string
    {
        $chosenFew = $asked !== null || $query->featuredOnly || $query->onSaleOnly;
        // Every product has one document where no language is asked for, or where one is and a product without
        // its words is listed by its own: the documents then leave nothing out.
        if (!$chosenFew && ($query->locale === null || $query->untranslated)) {
            return $table . ' WHERE ' . implode(' AND ', $where);
        }
        $documents = "{$this->tables->documents()} d";
        $where = [...$where, ...$this->documentConditions($query, $asked, $params)];

        return ($chosenFew ? "{$documents} STRAIGHT_JOIN {$table}" : "{$table} STRAIGHT_JOIN {$documents}") . " ON d.product_id = {$product} WHERE " . implode(' AND ', $where);
    }

    /**
     * What the document d must hold: the language's words, the words asked for, the marks.
     *
     * @return non-empty-list<string>
     */
    private function documentConditions(SearchQuery $query, ?SearchedWords $asked, SqlParams $params): array
    {
        $conditions = [$this->languageCondition($query, $params)];
        if ($asked !== null) {
            $conditions[] = $this->textCondition($asked, $params);
        }
        if ($query->featuredOnly) {
            $conditions[] = 'd.featured = 1';
        }
        if ($query->onSaleOnly) {
            $conditions[] = 'd.on_sale = 1';
        }

        return $conditions;
    }

    /**
     * The categories, brands and tags a product must be in, which the index keeps once for the product.
     *
     * @param string      $product the product's id, as the query around names it
     * @param string|null $except  leave out this facet's own condition, to count its values
     *
     * @return list<string>
     */
    private function termConditions(SearchQuery $query, string $product, SqlParams $params, ?string $except): array
    {
        $conditions = [];
        // Tags have no filter panel: their key is the facet's, which no count leaves out.
        foreach ([Facet::CATEGORIES => [Facets::CATEGORY, $query->categoryIds], Facet::BRANDS => [Facets::BRAND, $query->brandIds], Facets::TAG => [Facets::TAG, $query->tagIds]] as $key => [$facet, $ids]) {
            if ($ids !== [] && $except !== $key) {
                $conditions[] = \sprintf(
                    'EXISTS (SELECT 1 FROM %s t WHERE t.product_id = %s AND t.facet = %s AND t.value IN (%s))',
                    $this->tables->values(),
                    $product,
                    $params->add($facet),
                    $params->list(array_map(strval(...), $ids)),
                );
            }
        }

        return $conditions;
    }

    /**
     * One document of each product: in the language, its translation's, else its own; without one, its own.
     */
    private function languageCondition(SearchQuery $query, SqlParams $params): string
    {
        if ($query->locale === null) {
            return 'd.original = 1';
        }
        if (!$query->untranslated) {
            return 'd.locale = ' . $params->add($query->locale);
        }

        return \sprintf(
            '(d.locale = %s OR (d.original = 1 AND NOT EXISTS (SELECT 1 FROM %s w WHERE w.product_id = d.product_id AND w.locale = %s)))',
            $params->add($query->locale),
            $this->tables->documents(),
            $params->add($query->locale),
        );
    }

    /**
     * The products with a variant of every option chosen, where two filters or more are chosen and the products are
     * few; null otherwise. The total, the page and the counts of categories and brands all ask for the same ones,
     * and matching the filters' values variant by variant is the costly part: found once, the products are named
     * to each (PLAN 1036). The variants of one filter, or of a price, are read straight from an index, which
     * naming them does not beat.
     *
     * @return list<int>|null
     */
    private function productsFound(SearchQuery $query): ?array
    {
        if (\count(array_filter($query->options, static fn(OptionFilter $filter): bool => $filter->values !== [])) < 2) {
            return null;
        }
        $params = new SqlParams();
        $variants = $this->productsOfVariants($query, $params);
        if ($variants === null) {
            return null;
        }
        $found = $this->tables->connection()->fetchFirstColumn(\sprintf('SELECT DISTINCT found.product_id FROM (%s) found LIMIT %d', $variants, self::FEW_PRODUCTS + 1), $params->values());

        return \count($found) > self::FEW_PRODUCTS ? null : array_map(static fn(mixed $id): int => (int) self::scalar($id), $found);
    }

    /**
     * That the product has a variant meeting every condition on variants: one of those found, or asked anew.
     *
     * @param string         $product the product's id, as the query around names it
     * @param list<int>|null $found
     *
     * @return list<string>
     */
    private function ofVariants(SearchQuery $query, string $product, SqlParams $params, ?array $found): array
    {
        if ($found !== null) {
            return [$found === [] ? '1 = 0' : "{$product} IN (" . implode(', ', $found) . ')'];
        }
        $variants = $this->productsOfVariants($query, $params);

        return $variants === null ? [] : ["{$product} IN ({$variants})"];
    }

    /**
     * The products with a variant that meets every condition on variants together, as a query of their ids (a
     * product may come more than once); null where nothing is asked of variants.
     */
    private function productsOfVariants(SearchQuery $query, SqlParams $params): ?string
    {
        [$from, $where] = $this->variantsMatching($query, $params, null);

        return $where === [] ? null : "SELECT a.product_id FROM {$from} WHERE " . implode(' AND ', $where);
    }

    /**
     * The variants `a` that meet every condition on variants together: what to read them from, and the conditions
     * (none where nothing is asked of them). With an option chosen they are its values, joined by the variant to
     * the values of each other chosen one, so the database starts from the option whose chosen values are the
     * fewest rows; without, the variants themselves.
     *
     * @param string|null $except self::PRICE to leave the prices asked for out
     *
     * @return array{string, list<string>}
     */
    private function variantsMatching(SearchQuery $query, SqlParams $params, ?string $except): array
    {
        $first = null;
        $joins = '';
        foreach ($query->options as $index => $filter) {
            if ($filter->values === []) {
                continue;
            }
            if ($first === null) {
                $first = $filter;

                continue;
            }
            $alias = 'o' . $index;
            $joins .= \sprintf(' JOIN %s %s ON %2$s.variant_id = a.variant_id AND %s', $this->tables->values(), $alias, $this->chosen($filter, $alias, $params));
        }
        $own = $this->variantConditions($query, 'a', $params, $except);
        if ($first === null) {
            return ["{$this->tables->variants()} a", $own];
        }
        $values = "{$this->tables->values()} a{$joins}";

        // In brackets where it is a join: the documents are joined to all of it.
        return [$joins === '' ? $values : "({$values})", [$this->chosen($first, 'a', $params), ...$own]];
    }

    /**
     * An option of every chosen filter, held by the variant.
     *
     * @param string $variant the variant's id, as the query around names it
     *
     * @return list<string>
     */
    private function optionConditions(SearchQuery $query, string $variant, SqlParams $params, ?string $except): array
    {
        $conditions = [];
        foreach ($query->options as $index => $filter) {
            if ($filter->values !== [] && $filter->key !== $except) {
                $alias = 'o' . $index;
                $conditions[] = \sprintf('EXISTS (SELECT 1 FROM %s %s WHERE %s.variant_id = %s AND %s)', $this->tables->values(), $alias, $alias, $variant, $this->chosen($filter, $alias, $params));
            }
        }

        return $conditions;
    }

    /** One of the filter's chosen values, under one of its attribute names. */
    private function chosen(OptionFilter $filter, string $alias, SqlParams $params): string
    {
        return \sprintf(
            '%1$s.facet IN (%2$s) AND %1$s.value IN (%3$s)',
            $alias,
            $params->list(self::attributeFacets($filter)),
            $params->list(array_values(array_unique(array_map(Facets::value(...), $filter->values)))),
        );
    }

    /**
     * What a variant itself must be: in stock, within the prices. Each of a variant's values holds both too
     * (PLAN 1032), so they are asked of the values a query already reads.
     *
     * @param string $variant the variant, or a value of one, as the query around names it
     * @return list<string>
     */
    private function variantConditions(SearchQuery $query, string $variant, SqlParams $params, ?string $except): array
    {
        $conditions = [];
        if ($query->inStockOnly) {
            $conditions[] = "{$variant}.in_stock = 1";
        }
        if ($except !== self::PRICE) {
            if ($query->priceMin !== null) {
                $conditions[] = "{$variant}.price >= " . $params->add($query->priceMin);
            }
            if ($query->priceMax !== null) {
                $conditions[] = "{$variant}.price <= " . $params->add($query->priceMax);
            }
        }

        return $conditions;
    }

    /**
     * The words, the title holding the short ones; or the start of a SKU. The products of such SKUs are named by
     * their ids where they are few, and left out where there are none, so the words' own index finds the documents:
     * asked of every document, "or one of its SKUs starts so" had the database read them all.
     */
    private function textCondition(SearchedWords $asked, SqlParams $params): string
    {
        $parts = [];
        if ($asked->words->boolean !== null) {
            $parts[] = 'MATCH (d.title, d.text) AGAINST (' . $params->add($asked->words->boolean) . ' IN BOOLEAN MODE)';
        }
        foreach ($asked->words->shortWords as $word) {
            $parts[] = 'd.title LIKE ' . $params->add('%' . addcslashes($word, '%_\\') . '%');
        }
        $sku = match (true) {
            $asked->ofSku === null => \sprintf(
                'EXISTS (SELECT 1 FROM %s s WHERE s.product_id = d.product_id AND s.facet = %s AND s.value LIKE %s)',
                $this->tables->values(),
                $params->add(Facets::SKU),
                $params->add(self::skuStart($asked->text)),
            ),
            $asked->ofSku === [] => null,
            default => 'd.product_id IN (' . $params->list($asked->ofSku) . ')',
        };
        $words = $parts === [] ? null : implode(' AND ', $parts);

        return match (true) {
            $words === null => $sku ?? '1 = 0',
            $sku === null => "({$words})",
            default => "(({$words}) OR {$sku})",
        };
    }

    /**
     * The products with a SKU that starts with the words, where they are few; null where they are more.
     *
     * @return list<int>|null
     */
    private function productsOfSku(string $text): ?array
    {
        $found = $this->tables->connection()->fetchFirstColumn(
            \sprintf('SELECT DISTINCT s.product_id FROM %s s WHERE s.facet = ? AND s.value LIKE ? LIMIT %d', $this->tables->values(), self::FEW_SKUS + 1),
            [Facets::SKU, self::skuStart($text)],
        );

        return \count($found) > self::FEW_SKUS ? null : array_map(static fn(mixed $id): int => (int) self::scalar($id), $found);
    }

    /** The words as the start of a SKU, for LIKE. */
    private static function skuStart(string $text): string
    {
        return addcslashes(Facets::value($text), '%_\\') . '%';
    }

    private function order(SearchSort $sort, ?FullTextQuery $words, SqlParams $params): string
    {
        $shopOrder = 'd.menu_order ASC, d.title ASC, d.product_id ASC';

        return match ($sort) {
            SearchSort::Order => $shopOrder,
            // The title weighs more than the text.
            SearchSort::Relevance => $words?->boolean === null ? $shopOrder : \sprintf(
                'MATCH (d.title) AGAINST (%s IN BOOLEAN MODE) * 3 + MATCH (d.title, d.text) AGAINST (%s IN BOOLEAN MODE) DESC, %s',
                $params->add($words->boolean),
                $params->add($words->boolean),
                $shopOrder,
            ),
            SearchSort::Newest => 'd.published_at DESC, d.product_id DESC',
            SearchSort::Name => 'd.title ASC, d.product_id ASC',
            // Products whose price shoppers ask for come last either way.
            // Each as an index keeps them (search_cheapest, search_dearest), so a page is read in its order: the
            // document says that it has no price, and holds its highest price turned round, as both a "price IS
            // NULL" and a price downwards before a name upwards made the database sort every product (PLAN 1037).
            SearchSort::PriceAscending => 'd.unpriced ASC, d.price_min ASC, d.title ASC, d.product_id ASC',
            SearchSort::PriceDescending => 'd.unpriced ASC, d.price_down ASC, d.title ASC, d.product_id ASC',
        };
    }

    /**
     * @return list<string>
     */
    private static function attributeFacets(OptionFilter $filter): array
    {
        return array_values(array_unique(array_map(Facets::attribute(...), $filter->attributes)));
    }

    /** "12.5000" as "12.5". */
    private static function decimal(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    private static function scalar(mixed $value): string|int
    {
        return \is_int($value) || \is_string($value) ? $value : (is_numeric($value) ? (string) $value : '');
    }
}

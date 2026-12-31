<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Tests\Fixtures\MappedKeys;

/**
 * Product posts by id: name and whether published.
 */
final class InMemoryProductContent implements ProductContent
{
    /**
     * @param array<int, array{string, bool}> $posts id => [name, published]
     */
    public function __construct(private array $posts = []) {}

    /** Variation posts are numbered from here, apart from the products the tests number themselves. */
    private int $nextVariation = 1001;

    /** @var array<int, int> variation id => product id */
    public array $variations = [];

    /** @var array<int, array{categories: list<int>, brands: list<int>}> by product id: the terms it is filed in */
    public array $terms = [];

    /** @var array<int, int> each category below another, with the one above it */
    public array $parents = [];

    /** @var array<int, array{barcode: string, partNumber: string}> by product id */
    public array $identifiers = [];

    public function identifiers(array $productIds): array
    {
        return array_intersect_key($this->identifiers, array_flip($productIds));
    }

    public function copy(int $productId): int
    {
        if (!$this->exists($productId)) {
            throw new \RuntimeException(\sprintf('There is no product post %d to copy.', $productId));
        }
        $id = max([...array_keys($this->posts), 0]) + 1;
        $this->posts[$id] = [$this->name($productId) . ' (copy)', false];
        $this->terms[$id] = $this->termIds($productId);

        return $id;
    }

    public function add(int $id, string $name, bool $published = true): void
    {
        $this->posts[$id] = [$name, $published];
    }

    /** The post is deleted for good. */
    public function remove(int $id): void
    {
        unset($this->posts[$id], $this->terms[$id]);
    }

    public function exists(int $productId): bool
    {
        return isset($this->posts[$productId]);
    }

    public function isPublished(int $productId): bool
    {
        return $this->posts[$productId][1] ?? false;
    }

    /** Plain text, as WordPress's side reads the stored title: entities decoded, tags taken out. */
    public function name(int $productId): string
    {
        $decoded = html_entity_decode($this->posts[$productId][0] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(strip_tags((string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $decoded)));
    }

    public function idsNamed(string $words, int $limit, bool $publishedOnly = false): array
    {
        // As WordPress's search: each word in the name, in any order, as LIKE finds it; one letter alone is no word.
        $split = preg_split('/[\t ",+]+/', $words);
        $terms = array_values(array_filter($split === false ? [] : $split, static fn(string $word): bool => mb_strlen($word) > 1));
        $terms = $terms === [] ? [$words] : $terms;
        $ids = array_keys(array_filter($this->posts, static fn(array $post): bool => (!$publishedOnly || $post[1])
            && array_filter($terms, static fn(string $word): bool => !MappedKeys::contains($post[0], $word)) === []));
        rsort($ids);

        return \array_slice($ids, 0, $limit);
    }

    public function termIds(int $productId): array
    {
        $terms = $this->terms[$productId] ?? ['categories' => [], 'brands' => []];
        // Each category with every one above it.
        $categories = [];
        foreach ($terms['categories'] as $category) {
            for ($term = $category; $term !== null && !isset($categories[$term]); $term = $this->parents[$term] ?? null) {
                $categories[$term] = true;
            }
        }

        return ['categories' => array_keys($categories), 'brands' => $terms['brands']];
    }

    public function categoryLines(int $productId): array
    {
        $lines = [];
        foreach ($this->terms[$productId]['categories'] ?? [] as $category) {
            $line = [];
            for ($term = $category; $term !== null && !\in_array([$term], $line, true); $term = $this->parents[$term] ?? null) {
                $line[] = [$term];
            }
            $lines[] = $line;
        }

        return $lines;
    }

    public function productIdsInTerms(array $categoryIds, array $brandIds): array
    {
        $ids = [];
        foreach (array_keys($this->terms) as $productId) {
            // Its categories with those above them: in a category's products are those of the ones below it.
            $terms = $this->termIds($productId);
            if (array_intersect($terms['categories'], $categoryIds) !== [] || array_intersect($terms['brands'], $brandIds) !== []) {
                $ids[] = $productId;
            }
        }

        return $ids;
    }

    public function createVariation(int $productId, string $name): int
    {
        $id = $this->nextVariation++;
        $this->variations[$id] = $productId;

        return $id;
    }

    public function deleteVariation(int $variationId): void
    {
        unset($this->variations[$variationId]);
    }

    /** @var array<int, int> copied variation => the one it was copied from */
    public array $copiedVariations = [];

    public function copyVariation(int $fromVariationId, int $toVariationId): void
    {
        $this->copiedVariations[$toVariationId] = $fromVariationId;
    }
}
